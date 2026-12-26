<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'image_url' => $this->imageUrl(),
            'sort_order' => $this->sort_order,
            'hidden' => $this->hidden, // true = đang ẩn với khách
            'dishes_count' => $this->whenCounted('dishes'),
        ];
    }
}