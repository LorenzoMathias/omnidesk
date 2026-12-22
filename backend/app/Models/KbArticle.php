<?php

namespace App\Models;

use App\Enums\KbArticleStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class KbArticle extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'slug',
        'title',
        'content',
        'category',
        'status',
        'author_id',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => KbArticleStatus::class,
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (KbArticle $article): void {
            if (empty($article->slug)) {
                $article->slug = self::generateUniqueSlug($article->title);
            }

            if ($article->status === KbArticleStatus::Published && $article->published_at === null) {
                $article->published_at = now();
            }
        });

        static::updating(function (KbArticle $article): void {
            if ($article->isDirty('status') && $article->status === KbArticleStatus::Published && $article->published_at === null) {
                $article->published_at = now();
            }
        });
    }

    public static function generateUniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'article';
        $slug = $base;
        $counter = 2;

        while (self::withTrashed()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
