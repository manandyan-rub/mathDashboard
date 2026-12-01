<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An HTML slide template, compatible with cmsfly-postable layouts.
 */
#[Fillable(['name', 'slug', 'description', 'template', 'grayscale', 'active'])]
class Layout extends Model
{
    protected function casts(): array
    {
        return [
            'grayscale' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function rules(): HasMany
    {
        return $this->hasMany(Rule::class);
    }

    public function usesBody(): bool
    {
        return str_contains($this->template, ':body');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }
}
