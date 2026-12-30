<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;

test('uploaded public images are served without the public/storage link', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('hero-sliders/slide.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

    $response = $this->get('/storage/hero-sliders/slide.png')->assertOk()->assertHeader('Content-Type', 'image/png');
    expect($response->headers->get('Cache-Control'))->toContain('public')->toContain('max-age=2592000');
    $this->get('/storage/hero-sliders/missing.png')->assertNotFound();
});

test('private files stay out of reach of the public image address', function (): void {
    Storage::fake('public');
    Storage::fake('local');
    Storage::disk('local')->put('applications/cv.pdf', 'private');

    foreach (['applications/cv.pdf', '../private/applications/cv.pdf', '..%2Fprivate%2Fapplications%2Fcv.pdf', '..%5Cprivate%5Capplications%5Ccv.pdf'] as $path) {
        $this->get('/storage/'.$path)->assertNotFound();
    }
    $this->put('/storage/hack.php', ['x' => 1])->assertStatus(405);
});
