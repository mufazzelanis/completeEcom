<?php

namespace App\Console\Commands;

use App\Models\BlogPost;
use Illuminate\Console\Command;

class PublishScheduledBlogPosts extends Command
{
    protected $signature = 'blog:publish-scheduled';

    protected $description = 'Publish blog posts whose scheduled published_at time has arrived';

    public function handle(): int
    {
        // one by one through save(), not a bulk update: BlogPost's saved hook tells IndexNow
        // (Bing, Yandex) about the new post, and a bulk update skips model hooks
        $count = 0;
        BlogPost::where('status', 'scheduled')->where('published_at', '<=', now())->each(function (BlogPost $post) use (&$count) {
            $post->status = 'published';
            $post->save();
            $count++;
        });

        $this->info("Published {$count} scheduled post(s).");

        return self::SUCCESS;
    }
}
