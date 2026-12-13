<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Page extends Model
{
    protected $fillable = [
        'type', 'title', 'slug', 'excerpt', 'content', 'image', 'template',
        'is_active', 'sort_order', 'meta_title', 'meta_description', 'meta_keywords',
        'og_title', 'og_description', 'og_image', 'canonical_url',
    ];

    protected $casts = ['is_active' => 'boolean'];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($m) {
            if (empty($m->slug)) $m->slug = Str::slug($m->title);
        });
        // a live page added or changed → let IndexNow engines (Bing, Yandex, Seznam, Naver) recrawl it now
        static::saved(function ($m) {
            if ($m->is_active && $m->slug
                && ($m->wasRecentlyCreated || $m->wasChanged(['title', 'slug', 'content', 'is_active', 'meta_title', 'meta_description']))) {
                \App\Services\IndexNow::submit(route('pages.show', $m->slug));
            }
        });
    }

    // Sanitized on write, not read — content is rendered unescaped ({!! !!}) in
    // pages/show and pages/contact, so stored HTML must already be safe rather
    // than trusted at render time. 'rich_content' (not the minimal 'default'
    // profile) matches what the Summernote editor's toolbar actually produces.
    public function setContentAttribute($value)
    {
        $this->attributes['content'] = $value !== null ? \App\Support\RichContent::clean(self::fixLinks($value)) : $value;
    }

    /**
     * Links pasted from JSON / AI output arrive with escaped slashes — href="\/contact\/", which
     * the browser turns into /pages/%5C/contact%5C (live: Return Policy's "Contact Us" was broken).
     */
    public static function fixLinks(string $html): string
    {
        return preg_replace_callback('/\b(href|src)=(["\'])(.*?)\2/i', function ($m) {
            $url = str_ireplace(['%5C', '\\'], '', $m[3]);
            return $m[1] . '=' . $m[2] . $url . $m[2];
        }, $html) ?? $html;
    }

    public function scopeActive($query)  { return $query->where('is_active', true); }
    public function scopeStatic($query)  { return $query->where('type', 'static'); }
    public function scopeLanding($query) { return $query->where('type', 'landing'); }
    public function scopeSeo($query)     { return $query->where('type', 'seo'); }

    public function getRouteKeyName() { return 'slug'; }
}
