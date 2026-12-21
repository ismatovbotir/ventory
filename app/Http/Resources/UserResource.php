<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The signed-in user with their role and company, for the mobile app. */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $holding = $this->holding;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => [
                'key' => $this->role?->key,
                'name' => $this->role?->label(),
            ],
            'company' => $holding ? [
                'id' => $holding->id,
                'name' => $holding->name,
                'type' => $holding->types[0] ?? null, // main type; kept for v1 clients
                'types' => $holding->types,
                'type_name' => $holding->typeLabel(),
                'status' => $holding->status,
                'status_name' => __('company.'.$holding->status),
            ] : null,
            // The app shows the full interface only when this is true.
            'can_use_panel' => $this->hasActiveCompany(),
        ];
    }
}
