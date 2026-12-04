<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An HTML slide template, compatible with cmsfly-postable layouts.
 *
 * Layouts made in the visual editor also keep their design (the layers), so
 * they can be edited visually again; the template is generated from it.
 */
#[Fillable(['name', 'slug', 'description', 'template', 'design', 'grayscale', 'active'])]
class Layout extends Model
{
    protected function casts(): array
    {
        return [
            'grayscale' => 'boolean',
            'active' => 'boolean',
            'design' => 'array',
        ];
    }

    public function rules(): HasMany
    {
        return $this->hasMany(Rule::class);
    }

    public function isVisual(): bool
    {
        return ! empty($this->design);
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
