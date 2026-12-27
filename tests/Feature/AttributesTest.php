<?php

it('escapes attribute values', function () {
    $html = $this->picturesque('landscape')
        ->default('300x200')
        ->alt("Anna's \"photo\"")
        ->class("[&>img]:content-['x']")
        ->style("font-family: 'Arial'")
        ->generate()
        ->html();

    expect($html)
        ->toContain("alt='Anna&#039;s &quot;photo&quot;'")
        ->toContain("class='[&amp;&gt;img]:content-[&#039;x&#039;]'")
        ->toContain("style='font-family: &#039;Arial&#039;'");
});

it('does not escape entities twice', function () {
    $html = $this->picturesque('landscape')->default('300x200')->alt('Anna&#039;s photo &amp; more')->generate()->html();

    expect($html)->toContain("alt='Anna&#039;s photo &amp; more'");
});

it('returns unescaped values as json', function () {
    $json = $this->picturesque('landscape')->default('300x200')->alt("Anna's photo")->generate()->json();

    expect(json_decode($json, true)['img']['alt'])->toBe("Anna's photo");
});

it('keeps an empty alt text empty when full stops are enabled', function () {
    config(['picturesque.alt_fullstop' => true]);
    $this->assets['landscape']->set('alt', 'From the asset');

    $html = $this->picturesque('landscape')->default('300x200')->alt('')->generate()->html();

    expect($html)->toContain("alt=''");
});
