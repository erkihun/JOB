<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PublicNoticeType;
use App\Models\PublicNotice;
use Illuminate\Database\Eloquent\Factories\Factory;

class PublicNoticeFactory extends Factory
{
    protected $model = PublicNotice::class;

    public function definition(): array
    {
        return [
            'type' => PublicNoticeType::General,
            'title' => ['am' => 'ማስታወቂያ '.fake()->unique()->numerify('####'), 'en' => ''],
            'content' => ['am' => '<p>የማስታወቂያው ጽሑፍ።</p>', 'en' => ''],
            'is_urgent' => false,
            'is_published' => true,
            'published_at' => now()->subHour(),
            'visible_until' => null,
        ];
    }
}
