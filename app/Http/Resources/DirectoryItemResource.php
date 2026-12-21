<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One entry of a system directory (category, brand, country, region, city).
 * `name` is in the language of the Accept-Language header. Parent ids, icon
 * and image appear only for directories that have them.
 */
class DirectoryItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $row = $this->resource->getAttributes();
        $data = ['id' => $this->id, 'name' => $this->label()];

        foreach (['parent_id', 'country_id', 'region_id'] as $column) {
            if (array_key_exists($column, $row)) {
                $data[$column] = $row[$column];
            }
        }

        if (array_key_exists('icon', $row)) {
            $data['icon'] = $row['icon'];
            $data['icon_url'] = $row['icon'] ? asset('icons/inventory/'.$row['icon'].'.svg') : null;
        }

        if (array_key_exists('image', $row)) {
            $data['image_url'] = $this->imageUrl();
        }

        return $data;
    }
}
