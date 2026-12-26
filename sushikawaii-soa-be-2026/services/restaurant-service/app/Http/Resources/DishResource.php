<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DishResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'price' => $this->price,
            'stock' => $this->stock,               // số suất còn lại (0 = hết)
            'image_url' => $this->imageUrl(),      // ảnh riêng hoặc ảnh danh mục
            'has_own_image' => (bool) $this->image, // true nếu món có ảnh riêng
            'status' => $this->status,             // available | sold_out | hidden
            'is_featured' => $this->is_featured,
            'rating' => $this->rating,
            'category' => [
                'id' => $this->category?->id,
                'slug' => $this->category?->slug,
                'name' => $this->category?->name,
                'hidden' => (bool) $this->category?->hidden,
            ],
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}