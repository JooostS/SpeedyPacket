<?php

namespace App\Http\Resources;

use App\Models\Package;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * De gegevens van een afgeleverd pakket voor op de factuur (UC-39 stap 3).
 *
 * @mixin Package
 */
class BillingPackageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'package_number' => $this->package_number,
            'status' => $this->status->code,
            'delivery_date' => $this->delivery_date->toDateString(),
            'delivered_at' => $this->deliveredAt()?->toIso8601String(),
            // de verzender is de klant die de factuur krijgt
            'sender' => [
                'name' => $this->sender->name,
                'company_name' => $this->sender->company_name,
                'email' => $this->sender->email,
                'street' => $this->sender->street,
                'house_number' => $this->sender->house_number,
                'postcode' => $this->sender->postcode,
                'city' => $this->sender->city,
            ],
            'recipient' => [
                'name' => $this->recipient_name,
                'street' => $this->delivery_street,
                'house_number' => $this->delivery_house_number,
                'postcode' => $this->delivery_postcode,
                'city' => $this->delivery_city,
            ],
            'province' => $this->province->name,
            'weight_g' => $this->weight_g,
            'length_cm' => $this->length_cm,
            'width_cm' => $this->width_cm,
            'height_cm' => $this->height_cm,
            'price_class' => $this->priceClass->name,
            'price' => $this->price,
        ];
    }
}
