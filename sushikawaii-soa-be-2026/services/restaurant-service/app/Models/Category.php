<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $attributes = ['sort_order' => 0, 'hidden' => false];

    protected $fillable = ['name', 'slug', 'image', 'sort_order'];

    protected $casts = ['sort_order' => 'integer', 'hidden' => 'boolean'];

    public function dishes(): HasMany
    {
        return $this->hasMany(Dish::class);
    }

    public function imageUrl(): ?string
    {
        return Image::url($this->image);
    }
}
