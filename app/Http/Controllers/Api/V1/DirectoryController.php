<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DirectoryItemResource;
use App\Support\Directories;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Read-only system directories for the mobile app: categories, brands,
 * countries, regions, cities. Filter children with ?parent=<id>.
 * Only the super admin edits them, in the web panel.
 */
class DirectoryController extends Controller
{
    public function index(Request $request, string $type): AnonymousResourceCollection
    {
        $dir = Directories::get($type);
        $names = $dir['names'];

        $items = $dir['model']::query()
            ->when($dir['parent'] && $request->filled('parent'), fn ($q) => $q->where($dir['parent']['column'], $request->integer('parent')))
            ->orderBy(in_array('ru', $names, true) ? 'ru' : $names[0])
            ->get();

        return DirectoryItemResource::collection($items);
    }
}
