<?php

use App\Support\ProofImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('converts and downscales a proof image to webp', function () {
    Storage::fake('public');

    $path = UploadedFile::fake()
        ->image('proof.png', 2400, 1200)
        ->store('deliveries/proofs', 'public');

    $webp = ProofImage::webp($path);

    Storage::disk('public')->assertExists($webp);
    Storage::disk('public')->assertMissing($path);

    expect($webp)->toEndWith('.webp');

    [$width, $height] = getimagesize(Storage::disk('public')->path($webp));

    expect($width)->toBe(1600)
        ->and($height)->toBe(800);
});
