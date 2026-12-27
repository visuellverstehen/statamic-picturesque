<?php

/**
 * Every candidate of the first source as [descriptor => [width, height]], taken from the glide urls.
 */
function candidates(array $data, string $source = 'default/webp'): array
{
    return collect(explode(',', $data['sources'][$source]['srcset']))
        ->mapWithKeys(function ($candidate) {
            [$url, $descriptor] = explode(' ', $candidate);
            parse_str(parse_url(html_entity_decode($url), PHP_URL_QUERY), $query);

            return [$descriptor => [$query['w'], $query['h']]];
        })
        ->all();
}

it('stops at the width of the original when using sizes', function () {
    $data = $this->picturesque('small')->default('480 | 16:9 | 100vw')->generate()->data();

    expect(candidates($data))->toBe([
        '480w' => ['480', '270'],
        '624w' => ['624', '351'],
    ]);
});

it('uses the real density of the largest possible image when using dpr', function () {
    $data = $this->picturesque('small')->default('480 | 16:9')->generate()->data();

    expect(candidates($data))->toBe([
        '1x' => ['480', '270'],
        '1.3x' => ['624', '351'],
    ]);
});

it('shrinks a requested size that is larger than the original', function (string $size, array $expected) {
    $data = $this->picturesque('small')->default($size)->generate()->data();

    expect(candidates($data))->toBe($expected)
        ->and([$data['img']['width'], $data['img']['height']])->toBe(array_map('intval', reset($expected)));
})->with([
    'keeping the ratio of the original' => ['1200 | auto | 100vw', ['624w' => ['624', '390']]],
    'limited by the height' => ['800x780', ['1x' => ['400', '390']]],
    'with several widths' => ['300,1200 | auto | 100vw', [
        '300w' => ['300', '188'],
        '450w' => ['450', '281'],
        '600w' => ['600', '375'],
        '624w' => ['624', '390'],
    ]],
]);

it('considers the zoom of the focal point', function () {
    $this->assets['small']->set('focus', '50-50-2');

    $data = $this->picturesque('small')->default('200 | auto | 100vw')->generate()->data();

    expect(array_keys(candidates($data)))->toBe(['200w', '300w', '312w']);
});

it('respects how a fit mode uses the original', function (string $fit, array $descriptors) {
    $data = $this->picturesque('small')
        ->default('480x480 | auto | 100vw')
        ->glideParams(['fit' => $fit])
        ->generate()
        ->data();

    expect(array_keys(candidates($data)))->toBe($descriptors);
})->with([
    'crop is limited by the shorter side' => ['crop', ['390w']],
    'contain is limited by the longer side' => ['contain', ['480w', '624w']],
    'fill keeps its canvas' => ['fill', ['480w', '720w', '960w']],
]);

it('only creates whole pixels', function () {
    $data = $this->picturesque('landscape')->default('375 | 16:9 | 100vw')->generate()->data();

    expect(candidates($data))->toBe([
        '375w' => ['375', '211'],
        '563w' => ['563', '316'],
        '750w' => ['750', '422'],
    ]);
});

it('gives the img element the ratio of the default source', function (string $size, string $query) {
    $data = $this->picturesque('small')->default($size)->generate()->data();

    expect(html_entity_decode($data['img']['src']))->toContain($query);
})->with([
    ['480 | 16:9', 'w=300&h=169'],
    ['480x480', 'w=300&h=300'],
    ['112 | 1:1', 'w=300&h=300'],
]);

it('does not enlarge the img element without a default source', function () {
    config(['picturesque.min_width' => 1000]);

    $data = $this->picturesque('small')->breakpoint('md', '300')->generate()->data();

    expect($data['img'])->toMatchArray(['width' => 624, 'height' => 390]);
});
