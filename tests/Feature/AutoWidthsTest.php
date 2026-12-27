<?php

use VV\Picturesque\PicturesqueException;

beforeEach(function () {
    config(['picturesque.auto_widths' => [320, 640, 1280, 2560]]);
});

it('offers the configured widths up to the original', function (string $asset, string $size, array $expected) {
    $data = $this->picturesque($asset)->default($size)->generate()->data();

    expect(candidates($data))->toBe($expected)
        ->and($data['sources']['default/webp']['sizes'])->toBe('100vw');
})->with([
    'large original' => ['landscape', 'auto | auto | 100vw', [
        '1600w' => ['1600', '900'],
        '1280w' => ['1280', '720'],
        '640w' => ['640', '360'],
        '320w' => ['320', '180'],
    ]],
    'small original' => ['small', 'auto | 16:9 | 100vw', [
        '624w' => ['624', '351'],
        '320w' => ['320', '180'],
    ]],
    'with a maximum' => ['landscape', 'auto:900 | 16:9 | 100vw', [
        '900w' => ['900', '506'],
        '640w' => ['640', '360'],
        '320w' => ['320', '180'],
    ]],
    'with a maximum above the original' => ['small', 'auto:900|auto|100vw', [
        '624w' => ['624', '390'],
        '320w' => ['320', '200'],
    ]],
]);

it('uses the largest width for the width and height attributes', function () {
    $data = $this->picturesque('small')->default('auto | 16:9 | 100vw')->generate()->data();

    expect($data['sources']['default/webp'])->toMatchArray(['width' => 624, 'height' => 351])
        ->and($data['img'])->toMatchArray(['width' => 624, 'height' => 351]);
});

it('works in breakpoints and next to fixed widths', function () {
    $data = $this->picturesque('landscape')
        ->default('300 | 1:1')
        ->breakpoint('md', 'auto:800 | 16:9 | 50vw')
        ->generate()
        ->data();

    expect(array_keys(candidates($data, 'md/webp')))->toBe(['800w', '640w', '320w'])
        ->and(array_keys(candidates($data)))->toBe(['1x', '2x']);
});

it('requires sizes', function () {
    $this->picturesque('landscape')->default('auto | 16:9')->generate();
})->throws(PicturesqueException::class, 'require a sizes value');

it('rejects an invalid maximum', function () {
    $this->picturesque('landscape')->default('auto:large | 16:9 | 100vw')->generate();
})->throws(PicturesqueException::class);
