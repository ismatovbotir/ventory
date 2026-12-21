<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Photos (e.g. maintenance test prints) are kept in a Telegram group, not on
 * our disk: the bot posts the photo to TELEGRAM_MEDIA_CHAT_ID and we store
 * only Telegram's file_id. To show it, the app asks Telegram for the file
 * and streams it, so the bot token never reaches the browser.
 *
 * Without a bot token, in local development only, photos go to the public
 * disk and the id is "local:<path>", so tests and demos work offline.
 */
class TelegramMedia
{
    public function configured(): bool
    {
        return filled(config('services.telegram.bot_token')) && filled(config('services.telegram.media_chat_id'));
    }

    /** Send a photo to the media group; returns the id to store. */
    public function store(UploadedFile $photo, string $caption): string
    {
        if (! $this->configured()) {
            if (app()->environment('local', 'testing')) {
                return 'local:'.$photo->store('telegram-local', 'public');
            }

            throw ValidationException::withMessages(['photos' => __('Photo storage (Telegram) is not set up. Ask the platform administrator.')]);
        }

        $response = Http::timeout(30)
            ->attach('photo', $photo->get(), $photo->getClientOriginalName() ?: 'photo.jpg')
            ->post($this->api('sendPhoto'), [
                'chat_id' => config('services.telegram.media_chat_id'),
                'caption' => mb_substr($caption, 0, 1024),
            ]);

        $sizes = $response->json('result.photo');
        if (! $response->successful() || ! $response->json('ok') || empty($sizes)) {
            report(new \RuntimeException('Telegram sendPhoto failed: '.$response->status().' '.$response->json('description')));
            throw ValidationException::withMessages(['photos' => __('The photo could not be sent to Telegram. Try again.')]);
        }

        // The last size is the largest.
        return end($sizes)['file_id'];
    }

    /** Raw bytes and content type of a stored photo, or null when it is gone. */
    public function fetch(string $id): ?array
    {
        if (str_starts_with($id, 'local:')) {
            $path = substr($id, 6);

            return Storage::disk('public')->exists($path)
                ? ['body' => Storage::disk('public')->get($path), 'type' => Storage::disk('public')->mimeType($path) ?: 'image/jpeg']
                : null;
        }

        if (! filled(config('services.telegram.bot_token'))) {
            return null;
        }

        $path = Http::timeout(15)->get($this->api('getFile'), ['file_id' => $id])->json('result.file_path');
        if (! $path) {
            return null;
        }

        $file = Http::timeout(30)->get('https://api.telegram.org/file/bot'.config('services.telegram.bot_token').'/'.$path);

        return $file->successful() ? ['body' => $file->body(), 'type' => $file->header('Content-Type') ?: 'image/jpeg'] : null;
    }

    private function api(string $method): string
    {
        return 'https://api.telegram.org/bot'.config('services.telegram.bot_token').'/'.$method;
    }
}
