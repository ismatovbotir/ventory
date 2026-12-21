<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Every signed-in page uses the full width: no card, form or wrapper of a page is narrowed. */
class LayoutTest extends TestCase
{
    public function test_pages_are_full_width(): void
    {
        $narrow = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            preg_match_all('/<(?:form|div|section|article)\b[^>]*max-width:\s*(\d+)px/', $file->getContents(), $found);
            foreach ($found[1] as $width) {
                if ($width >= 600) {
                    $narrow[] = $file->getRelativePathname().": {$width}px";
                }
            }
            if (preg_match('/<(?:form|div)\b[^>]*class="card[^>]*max-width/', $file->getContents())) {
                $narrow[] = $file->getRelativePathname().': card';
            }
        }

        $this->assertSame([], $narrow);
        $this->assertDoesNotMatchRegularExpression('/^\.(main|guide|loc|fields)\{[^}]*max-width/m', File::get(resource_path('css/app.css')));
    }
}
