<?php

namespace App\Http\Resources;

use App\Enums\Permission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'email_verified' => $this->hasVerifiedEmail(),
            'phone' => $this->phone,
            'is_active' => $this->is_active,
            'roles' => $this->whenLoaded('roles', fn () => $this->getRoleNames()),
            // With billing off there is nothing to manage, so the screens
            // gated on billing.manage (plans, trial banner) stay hidden.
            'permissions' => $this->whenLoaded('roles', fn () => $this->getAllPermissions()
                ->pluck('name')
                ->when(! config('billing.enabled'), fn ($names) => $names->reject(
                    fn (string $name) => $name === Permission::ManageBilling->value,
                ))
                ->values()),
            // Platform-wide switches the SPA needs (e.g. hide Admin → Payments).
            'features' => [
                'billing' => (bool) config('billing.enabled'),
                'email_verification' => (bool) config('auth.verification.required'),
            ],
            'created_at' => $this->created_at,
        ];
    }
}
