<?php

namespace App\Services;

use App\Jobs\SendCompanyAlert;
use App\Models\Asset;
use App\Models\Consumable;
use App\Models\Holding;
use App\Models\Offer;
use App\Models\Role;
use App\Models\Sale;
use App\Models\ServiceAgreement;
use App\Models\ServiceRequest;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Tenant;
use App\Support\Visibility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Telegram messages of a company: what is sent, and to whom.
 *
 * The owner chooses the recipients of every message type on Company profile (holdings.telegram_alerts):
 * the owner, the team group (holdings.telegram_group_id), the responsible staff, or any mix. Default: the owner.
 * People get messages only after connecting their own Telegram (TelegramLink).
 *
 * Messages go through Telegram, so they hold no prices, serial numbers, contacts or free text: only what happened and a link.
 */
class CompanyAlerts
{
    public const OWNER = 'owner';

    public const GROUP = 'group';

    public const STAFF = 'staff';

    public const RECIPIENTS = [self::OWNER, self::GROUP, self::STAFF];

    /** Message type => company types that get it, and the permission that makes someone "responsible staff". Text: alert.* */
    public const TYPES = [
        'maintenance' => [['retail', 'supplier'], 'maintenance.run'],
        'agreement' => [['retail', 'supplier'], 'service.partners'],
        'ticket' => [['retail'], 'tickets.manage'],
        'service' => [['retail'], 'service.request'],
        'repair' => [['supplier'], 'service.manage'],
        'sale' => [['retail', 'supplier'], 'purchases.accept'],
        'sale_answer' => [['supplier'], 'sales.manage'],
        'low_stock' => [['retail', 'supplier'], 'stock.manage'],
        'tender' => [['retail', 'supplier'], 'offers.manage'], // selling side: invited to a tender, offer chosen or not
        'offer' => [['retail', 'supplier'], 'purchasing.manage'], // buying side: an offer sent, changed or declined
    ];

    public function __construct(private MaintenanceService $maintenance, private MaintenancePerformers $performers) {}

    /** @return string[] the message types this company gets */
    public static function typesFor(Holding $holding): array
    {
        return array_keys(array_filter(self::TYPES, fn ($t) => array_filter($t[0], $holding->hasType(...)) !== []));
    }

    /** @return string[] chosen recipients of a type; the owner until something is chosen */
    public static function chosen(Holding $holding, string $type): array
    {
        return $holding->telegram_alerts[$type] ?? [self::OWNER];
    }

    /**
     * Queue a message, one job per recipient, so a retry never repeats the others' messages.
     *
     * @param  string  $state  what the subject must still look like when the message goes out (see text())
     * @param  User|null  $by  who did it: they don't need a message about it
     */
    public static function send(string $type, string $holdingId, ?Model $subject = null, string $state = '', ?User $by = null): void
    {
        if (! TelegramBot::configured() || ! ($holding = Holding::find($holdingId))) {
            return;
        }
        foreach (self::recipients($holding, $type, $subject) as $to) {
            if ($to !== $by?->id) {
                SendCompanyAlert::dispatch($type, $holding->id, $to, $subject?->getKey(), $state)->afterCommit();
            }
        }
    }

    /** @return string[] 'group' and user ids that can get this message now */
    public static function recipients(Holding $holding, string $type, ?Model $subject = null): array
    {
        if (! $holding->isActive() || ! in_array($type, self::typesFor($holding), true)) {
            return [];
        }
        $chosen = self::chosen($holding, $type);
        $people = User::active()->where('holding_id', $holding->id)->whereNotNull('telegram_chat_id')->with('role')->get()
            ->filter(fn (User $u) => ($u->isOwner() && in_array(self::OWNER, $chosen, true))
                || (in_array(self::STAFF, $chosen, true) && self::responsible($u, $type, $subject)));

        return [...(in_array(self::GROUP, $chosen, true) && $holding->telegram_group_id ? [self::GROUP] : []), ...$people->pluck('id')->all()];
    }

    /** Whose work the message is about: the one person when it is known, else everyone who may do it. */
    private static function responsible(User $user, string $type, ?Model $subject): bool
    {
        if ($user->isOwner() || ! $user->can(self::TYPES[$type][1])) {
            return false; // the owner has a column of their own
        }

        return match ($type) {
            'ticket' => $subject?->assignee_id ? $subject->assignee_id === $user->id : ! Visibility::limited($user),
            'service' => $subject?->user_id === $user->id, // who made the request
            'low_stock' => ! Visibility::limited($user), // counted over the whole company
            default => true,
        };
    }

    /** The text for one reader ($reader null = the group), or null when there is nothing (more) to tell. */
    public function text(string $type, Holding $holding, ?User $reader, ?string $subjectId, string $state, string $locale): ?string
    {
        $lines = Tenant::asSystem(fn () => match ($type) {
            'maintenance' => $this->maintenanceText($holding, $reader, $locale),
            'agreement' => $this->agreementText($holding, $subjectId, $state, $locale),
            'ticket' => $this->ticketText($holding, $subjectId, $locale),
            'service', 'repair' => $this->serviceText($type, $holding, $subjectId, $state, $locale),
            'sale', 'sale_answer' => $this->saleText($type, $holding, $subjectId, $state, $locale),
            'low_stock' => $this->stockText($holding, $subjectId, $locale),
            'tender', 'offer' => $this->offerText($type, $holding, $subjectId, $state, $locale),
        });

        return $lines ? implode("\n", array_filter($lines)) : null;
    }

    /** Daily: overdue tests and those due today or tomorrow. Staff: only the tests this company runs itself. */
    private function maintenanceText(Holding $holding, ?User $reader, string $locale): ?array
    {
        $viewer = $reader ?? $this->owner($holding);
        if (! $viewer) {
            return null;
        }
        $assets = Asset::where('holding_id', $holding->id)->where('status', Asset::INSTALLED)->visibleTo($viewer)->with('product.category')->get();
        if ($holding->hasType('supplier') && ! Visibility::limited($viewer)) {
            $assets = $assets->concat($this->performers->clientDevices($holding->id));
        }
        $plan = $this->performers->assign($this->maintenance->plan($assets), $holding->id);
        $ours = fn (array $row) => ! $row['agreement'] || $row['agreement']->center_holding_id === $holding->id;
        if ($reader && ! $reader->isOwner()) {
            $plan = $plan->filter($ours);
        }
        $overdue = $plan->where('status', 'overdue');
        $soon = $plan->filter(fn ($r) => $r['status'] !== 'overdue' && $r['due']?->lte(today()->addDay()));
        if ($overdue->isEmpty() && $soon->isEmpty()) {
            return null;
        }

        return [
            __('Maintenance tests', [], $locale),
            $overdue->isEmpty() ? null : __('Overdue', [], $locale).': '.$overdue->count(),
            ...$this->byCenter($overdue->reject($ours)),
            $soon->isEmpty() ? null : __('Due today or tomorrow', [], $locale).': '.$soon->count(),
            ...$this->byCenter($soon->reject($ours)),
            route('maintenance.index', $overdue->isEmpty() ? ['tab' => 'soon'] : []),
        ];
    }

    /** "– TexServis: 4", for tests a service center has to run. */
    private function byCenter(Collection $rows): array
    {
        return $rows->countBy(fn ($r) => $r['agreement']->centerName())->map(fn ($n, $name) => "– {$name}: {$n}")->values()->all();
    }

    /** $state: "<step>:<version>" (told to the other company while nothing changed since), or the end date (reminder to both). */
    private function agreementText(Holding $holding, ?string $id, string $state, string $locale): ?array
    {
        $a = ServiceAgreement::where(fn ($q) => $q->where('holding_id', $holding->id)->orWhere('center_holding_id', $holding->id))->with(['link.center', 'holding'])->find($id);
        [$step, $version] = array_pad(explode(':', $state, 2), 2, null);
        $title = match (true) {
            ! $a => null,
            $version === null => $a->ends_on->toDateString() === $state && $a->inForce() ? 'Service agreement ends' : null,
            $a->version !== (int) $version => null,
            default => [
                'requested' => 'New request for a service agreement', 'offered' => 'A supplier sent you an agreement', 'accepted' => 'Service agreement accepted',
                'rejected' => 'The client rejected your agreement', 'declined' => 'The supplier declined your request', 'ended' => 'The client ended the service agreement early',
            ][$step] ?? null,
        };

        return $title ? [
            __($title, [], $locale).($a->number ? ': № '.$a->number : ''),
            $a->holding_id === $holding->id ? __('Supplier', [], $locale).': '.$a->centerName() : __('Client', [], $locale).': '.$a->holding->name,
            in_array($step, ['requested', 'declined'], true) ? null : __('Until (last day)', [], $locale).': '.$a->ends_on->format('d.m.Y'),
            route('agreements.show', $a),
        ] : null;
    }

    private function ticketText(Holding $holding, ?string $id, string $locale): ?array
    {
        $ticket = Ticket::where('holding_id', $holding->id)->with('branch')->find($id);

        return $ticket?->isOpen() ? [
            __('New ticket', [], $locale).' '.$ticket->code(),
            __('ticket.type.'.$ticket->type, [], $locale).($ticket->priority === 'high' ? ' · '.__('Priority', [], $locale).': '.__('priority.high', [], $locale) : ''),
            __('Branch', [], $locale).': '.$ticket->branch?->name,
            route('tickets.show', $ticket),
        ] : null;
    }

    /** Between a chain and its center; $state: the request's status, or "quote_…". */
    private function serviceText(string $type, Holding $holding, ?string $id, string $state, string $locale): ?array
    {
        $request = ServiceRequest::where($type === 'repair' ? 'center_holding_id' : 'holding_id', $holding->id)->with(['link.center', 'link.holding'])->find($id);
        $now = $request && str_starts_with($state, 'quote_') ? 'quote_'.$request->quote_status : $request?->status;
        if (! $request || $now !== $state) {
            return null;
        }

        return [
            __('alert.'.$type.'.'.$state, [], $locale).' '.$request->code(),
            $type === 'repair' ? __('Client', [], $locale).': '.$request->link->chainName() : __('Supplier', [], $locale).': '.$request->link->centerName(),
            route('service.show', $request),
        ];
    }

    /** $state: the sale's version and status, so a corrected or answered document is not announced twice. */
    private function saleText(string $type, Holding $holding, ?string $id, string $state, string $locale): ?array
    {
        $sale = Sale::where($type === 'sale' ? 'buyer_holding_id' : 'holding_id', $holding->id)->find($id);
        if (! $sale || $sale->version.':'.$sale->status !== $state) {
            return null;
        }

        return $type === 'sale' ? [
            __('New incoming sale', [], $locale).' '.$sale->code(),
            __('Seller', [], $locale).': '.$sale->sellerName(),
            $sale->lines ? __('Devices', [], $locale).': '.count($sale->lines) : null,
            $sale->goods ? __('Consumables', [], $locale).': '.count($sale->goods) : null,
            route('purchases.show', $sale),
        ] : [
            __('alert.sale_answer.'.$sale->status, [], $locale).' '.$sale->code(),
            __('Client', [], $locale).': '.$sale->buyerName(),
            route('sales.show', $sale),
        ];
    }

    /** $state: the offer's status and version, so a changed or answered offer is not announced twice. */
    private function offerText(string $type, Holding $holding, ?string $id, string $state, string $locale): ?array
    {
        $offer = Offer::withoutGlobalScopes()->where($type === 'tender' ? 'holding_id' : 'buyer_holding_id', $holding->id)->find($id);
        if (! $offer || $offer->status.':'.$offer->version !== $state) {
            return null;
        }

        return $type === 'tender' ? [
            __('alert.tender.'.$offer->status, [], $locale).' '.$offer->code(),
            __('Tender', [], $locale).': '.($offer->request['code'] ?? '').' · '.__('Client', [], $locale).': '.$offer->buyerName(),
            $offer->status === Offer::REQUESTED && ! empty($offer->request['reply_by']) ? __('Reply by', [], $locale).': '.Carbon::parse($offer->request['reply_by'])->format('d.m.Y') : null,
            route('offers.show', $offer),
        ] : [
            __('alert.offer.'.$offer->status, [], $locale).' '.($offer->request['code'] ?? ''),
            __('Supplier', [], $locale).': '.$offer->supplierName(),
            route('tenders.show', $offer->tender_id),
        ];
    }

    private function stockText(Holding $holding, ?string $id, string $locale): ?array
    {
        $item = Consumable::where('holding_id', $holding->id)->with('unit')->find($id);
        $stock = $item ? app(ConsumableService::class)->total($item) : 0;

        return $item && $item->min_stock !== null && $stock < $item->min_stock ? [
            __('Low stock', [], $locale).': '.$item->name,
            __('In stock', [], $locale).': '.Consumable::qty($stock).' · '.__('Minimum', [], $locale).': '.Consumable::qty($item->min_stock),
            route('consumables.index'),
        ] : null;
    }

    public function owner(Holding $holding): ?User
    {
        return User::active()->where('holding_id', $holding->id)->whereHas('role', fn ($q) => $q->where('key', Role::OWNER))->first();
    }
}
