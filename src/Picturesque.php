<?php

namespace VV\Picturesque;

use Illuminate\Support\Collection;
use Statamic\Assets\Asset;
use Statamic\Facades\Asset as AssetFacade;
use Statamic\Tags\Context;
use Statamic\Tags\Glide;
use Statamic\Tags\Parameters;
use Stringy\StaticStringy as Stringy;

class Picturesque
{
    private $asset;

    private $breakpoints;

    private $data;

    private $filetypes;

    private $glide;

    private $glideParams;

    private $glideSource;

    private $supportedFiletype;

    private $options;

    private $orientation;

    public function __construct(Asset|string $asset, ?Context $tagContext = null)
    {
        $this->asset = $asset;

        if (! $this->asset instanceof Asset && ! $this->asset = AssetFacade::find($asset)) {
            throw new PicturesqueException('Invalid asset source: ' . (string) $asset);
        }

        $this->breakpoints = collect();
        $this->orientation = 'landscape';
        $this->filetypes = $this->filetypes();
        $this->glideParams = [];

        $this->data = [
            'sources' => [],
            'img' => [],
        ];

        $this->options = collect([
            'alt' => null,
            'class' => '',
            'lazy' => config('picturesque.lazyloading'),
        ]);

        $this->setupGlide($tagContext);
    }

    public function alt(string $text): self
    {
        $this->options->put('alt', $text);

        return $this;
    }

    public function breakpoint(string $handle, string $params): self
    {
        $this->breakpoints()->put($handle, $params);

        return $this;
    }

    public function breakpoints(): Collection
    {
        return $this->breakpoints;
    }

    public function class(string $class): self
    {
        $this->options->put('class', $class);

        return $this;
    }

    public function css(string $css): self
    {
        return $this->class($css);
    }

    public function style(string $style): self
    {
        $this->options->put('style', $style);

        return $this;
    }

    public function data(): array
    {
        return $this->data;
    }

    public function default(string $params): self
    {
        $this->breakpoints()->put('default', $params);

        return $this;
    }

    public function format(array|string $format): self
    {
        if (is_string($format)) {
            $format = [$format];
        }

        $filetypes = collect($format)
            ->map(function ($item) {
                return in_array($item, config('picturesque.supported_filetypes')) ? $item : null;
            })
            ->filter()
            ->toArray();

        if (! empty($filetypes)) {
            $this->filetypes = $filetypes;
        } else {
            // get defaults from config
            $this->filetypes = $this->filetypes();
        }

        return $this;
    }

    public function generate(): self
    {
        if ($this->isGlideSupportedFiletype()) {
            // breakpoint-based sources
            if ($this->breakpoints->hasAny(array_keys(config('picturesque.breakpoints')))) {
                $this->data['sources'] = $this->makeSourcesForBreakpoints();
            }

            // non-breakpoint based image with `size` attribute
            if ($size = (string) $this->breakpoints->get('default')) {
                foreach ($this->filetypes() as $filetype) {
                    $this->data['sources']['default/' . $filetype] = $this->makeSource($size, $filetype);
                }
            }
        }

        $this->data['img'] = $this->makeImg();

        if (! empty($this->options['wrapperClass'])) {
            $this->data['wrapperClass'] = $this->options['wrapperClass'];
        }

        return $this;
    }

    public function glideParams(array $params): self
    {
        // Filter out width/height parameters
        $restrictedParams = ['width', 'w', 'height', 'h'];
        $filteredParams = [];

        foreach ($params as $key => $value) {
            if (! in_array($key, $restrictedParams)) {
                $filteredParams[$key] = $value;
            }
        }

        $this->glideParams = $filteredParams;

        return $this;
    }

    public function getAsset(): Asset
    {
        return $this->asset;
    }

    public function html(): string
    {
        $output = '<picture';

        if (! empty($this->data['wrapperClass'])) {
            $output .= " class='{$this->escape($this->data['wrapperClass'])}'";
        }

        $output .= '>';

        // sources
        foreach ($this->data['sources'] as $source) {
            $sourcetag = '<source';

            $sourcetag .= " type='{$source['type']}'";
            $sourcetag .= array_key_exists('media', $source) ? " media='{$this->escape($source['media'])}'" : '';
            $sourcetag .= " srcset='{$this->escape($source['srcset'])}'";
            $sourcetag .= array_key_exists('sizes', $source) ? " sizes='{$this->escape($source['sizes'])}'" : '';
            $sourcetag .= array_key_exists('width', $source) ? " width='{$source['width']}'" : '';
            $sourcetag .= array_key_exists('height', $source) ? " height='{$source['height']}'" : '';

            $sourcetag .= '>';
            $output .= $sourcetag;
        }

        // img tag
        $img = $this->data['img'];
        $output .= "<img src='{$this->escape($img['src'])}'";
        $output .= " alt='{$this->escape($img['alt'])}'";
        $output .= empty($img['class']) ? '' : " class='{$this->escape($img['class'])}'";
        $output .= empty($img['loading']) ? '' : " loading='{$img['loading']}'";
        $output .= empty($img['width']) ? '' : " width='{$img['width']}'";
        $output .= empty($img['height']) ? '' : " height='{$img['height']}'";
        $output .= empty($img['style']) ? '' : " style='{$this->escape($img['style'])}'";
        $output .= '>';

        $output .= '</picture>';

        return $output;
    }

    public function isGlideSupportedFiletype(): ?bool
    {
        if (! $this->getAsset()) {
            return null;
        }

        return $this->supportedFiletype;
    }

    public function json(): string
    {
        return json_encode($this->data);
    }

    public function lazy(bool $lazy): self
    {
        $this->options->put('lazy', $lazy);

        return $this;
    }

    public function orientation(string $orientation): self
    {
        if ($orientation !== 'landscape' && $orientation !== 'portrait') {
            $orientation = 'landscape';
        }

        $this->orientation = $orientation;

        return $this;
    }

    public function size(string $params): self
    {
        return $this->default($params);
    }

    public function wrapperClass(string $class): self
    {
        $this->options->put('wrapperClass', $class);

        return $this;
    }

    public function calcRatio(string $ratio): float
    {
        if ($ratio === 'auto') {
            return 1 / $this->getAsset()->ratio();
        }

        if (strpos($ratio, ':')) {
            $ratio = explode(':', $ratio);
        } elseif (strpos($ratio, '/')) {
            $ratio = explode('/', $ratio);
        } else {
            return (float) $ratio;
        }

        $w = (float) $ratio[0];
        $h = (float) $ratio[1];

        return (float) $h / $w;
    }

    private function evaluateFiletype(): string
    {
        $meta = $this->getAsset()->meta();

        if (! $meta ||
            ! array_key_exists('mime_type', $meta) ||
            ! is_string($meta['mime_type']) ||
            ! str_contains($meta['mime_type'], '/')
        ) {
            return null;
        }

        $filetype = strtolower(explode('/', $meta['mime_type'])[1]);

        $this->supportedFiletype = in_array(
            $filetype,
            config('picturesque.supported_filetypes')
        );

        return $filetype;
    }

    private function filetypes(): array
    {
        if ($this->filetypes) {
            return $this->filetypes;
        }

        $format = config('picturesque.default_filetype');

        // support legacy config values
        if (! is_array($format)) {
            $format = [$format];
        }

        $this->filetypes = $format;

        return $format;
    }

    private function makeAlt(): string
    {
        // An explicitly empty alt text marks the image as decorative, so only `null` falls back to the asset.
        if ($alt = $this->options->get('alt') ?? $this->getAsset()->data()->get('alt')) {
            $alt = strip_tags($alt);

            if (config('picturesque.alt_fullstop')) {
                $alt = Stringy::ensureRight($alt, '.');
            }

            return $alt;
        }

        return '';
    }

    private function makeClass(): string
    {
        if ($class = $this->options->get('class')) {
            return trim((string) $class);
        }

        return '';
    }

    /**
     * Generate a glide URL with the provided parameters.
     * The source asset is provided through the tag context.
     */
    private function makeGlideUrl($params)
    {
        $this->glide->params = Parameters::make(
            array_merge($params, $this->glideSource),
            $this->glide->context
        );

        return $this->glide->index();
    }

    private function makeImg()
    {
        $img = [
            'alt' => $this->makeAlt(),
        ];

        if (! $this->isGlideSupportedFiletype()) {
            $img['src'] = $this->getAsset()->url();
        } else {
            // Build params with custom glide params first, then required params
            $params = array_merge($this->glideParams, $this->fallbackSize());

            // Only set default fit if not provided in custom params
            if (! array_key_exists('fit', $this->glideParams)) {
                $params['fit'] = config('picturesque.default_glide_fit');
            }

            $img['src'] = $this->makeGlideUrl($params);
        }

        // css class
        $css = $this->makeClass();
        if (! empty($css)) {
            $img['class'] = $css;
        }

        // inline style
        $style = $this->options->get('style');
        if (! empty($style)) {
            $img['style'] = $style;
        }

        // lazy loading
        if ($this->options->get('lazy')) {
            $img['loading'] = 'lazy';
        }

        // width and height
        if ($this->breakpoints->has('default')) {
            // Use processed dimensions from default breakpoint
            $source = $this->sourceData($this->breakpoints->get('default'))['srcset'][0];

            $img['width'] = (int) round($source['width']);
            $img['height'] = (int) round($source['height']);
        } else {
            // Calculate dimensions based on the fallback width to match actual processed image
            $originalWidth = $this->getAsset()->width();
            $originalHeight = $this->getAsset()->height();

            if ($originalWidth && $originalHeight) {
                $processedWidth = $this->fallbackSize()['width'];
                $aspectRatio = $originalHeight / $originalWidth;
                $processedHeight = $processedWidth * $aspectRatio;

                $img['width'] = $processedWidth;
                $img['height'] = (int) round($processedHeight);
            }
        }

        return $img;
    }

    private function makeSource(string $params, string $format, ?string $breakpoint = null): array
    {
        $sourceData = $this->sourceData($params);
        $source = [];

        // type
        if (! in_array($format, config('picturesque.supported_filetypes'))) {
            throw new PicturesqueException('Cannot create source for this filetype: ' . $format);
        }
        $source['type'] = "image/{$format}";

        // media
        if ($breakpoint && array_key_exists($breakpoint, config('picturesque.breakpoints'))) {
            $source['media'] = '(min-width: ' . config('picturesque.breakpoints')[$breakpoint] . 'px)';
        }

        // srcset
        $source['srcset'] = $this->makeSrcset($sourceData, $format, $this->glideParams);

        // sizes
        if ($sourceData['sizes']) {
            $source['sizes'] = $sourceData['sizes'];
        }

        // width and height attributes
        // Use the primary (first) source for the attributes
        if (isset($sourceData['srcset'][0])) {
            $source['width'] = (int) round($sourceData['srcset'][0]['width']);
            $source['height'] = (int) round($sourceData['srcset'][0]['height']);
        }

        return $source;
    }

    private function makeSourcesForBreakpoints(): array
    {
        return collect($this->filetypes())
            ->map(function ($filetype) {
                return collect(config('picturesque.breakpoints'))
                    ->sortDesc()
                    ->mapWithKeys(function ($px, $breakpoint) use ($filetype) {
                        // mash together breakpoint and filetype
                        return ["{$breakpoint}/{$filetype}" => $px];
                    })
                    ->filter()
                    ->all();
            })
            ->collapse()
            ->sortDesc()
            ->map(function ($px, $breakpoint) {
                // untangle breakpoint and filetype again
                $breakpoint = explode('/', $breakpoint);
                $format = $breakpoint[1];
                $breakpoint = (string) $breakpoint[0];

                if ($srcData = $this->breakpoints->get($breakpoint)) {
                    return $this->makeSource($srcData, $format, $breakpoint);
                }
            })
            ->filter()
            ->all();
    }

    private function makeSrcset(array $sourceData, string $format, $glideOptions = []): string
    {
        if (! array_key_exists('format', $glideOptions)) {
            $glideOptions['format'] = $format;
        }

        // Use custom fit if provided, otherwise use default from config
        if (! array_key_exists('fit', $glideOptions)) {
            $glideOptions['fit'] = config('picturesque.default_glide_fit');
        }

        $hasSizes = (bool) $sourceData['sizes'];
        $factors = match (true) {
            $sourceData['auto'] => [1],
            $hasSizes => config('picturesque.size_multipliers'),
            default => config('picturesque.dpr'),
        };

        return collect($sourceData['srcset'])
            ->flatMap(fn ($source) => $this->makeCandidates($source, $factors, $hasSizes))
            // remove duplicate descriptors
            // (e. g. "300,600" with multipliers 1 and 2 both produce a 600w source)
            ->unique('descriptor')
            ->map(function ($candidate) use ($glideOptions) {
                $options = array_merge($glideOptions, [
                    'width' => $candidate['width'],
                    'height' => $candidate['height'],
                ]);

                return "{$this->makeGlideUrl($options)} {$candidate['descriptor']}";
            })
            ->implode(',');
    }

    /**
     * Multiplies a size with every factor, but only as far as the original image allows.
     * A 2x candidate of an image that is too small becomes the largest possible one, e. g. 1.3x.
     */
    private function makeCandidates(array $size, array $factors, bool $hasSizes): array
    {
        $limit = max(1, $this->maxScale($size));

        return collect($factors)
            ->map(function ($factor) use ($size, $limit, $hasSizes) {
                $factor = min($factor, $limit);
                $width = (int) round($size['width'] * $factor);

                return [
                    'width' => $width,
                    'height' => (int) round($size['height'] * $factor),
                    'descriptor' => $hasSizes ? "{$width}w" : round($factor, 2) . 'x',
                ];
            })
            ->all();
    }

    /**
     * How often a size fits into the original image before it would be enlarged.
     * Below 1 the original is too small. Fit modes that fill a canvas have no limit.
     */
    private function maxScale(array $size): float
    {
        $originalWidth = $this->getAsset()->width();
        $originalHeight = $this->getAsset()->height();

        if (! $originalWidth || ! $originalHeight) {
            return INF;
        }

        $scales = [$originalWidth / $size['width'], $originalHeight / $size['height']];
        $fit = $this->glideParams['fit'] ?? config('picturesque.default_glide_fit');

        return match (true) {
            str_starts_with($fit, 'crop'), $fit === 'cover' => min($scales) / $this->focalZoom($fit),
            in_array($fit, ['contain', 'max']) => max($scales),
            default => INF,
        };
    }

    /**
     * The zoom of the focal point (`x-y-zoom`) crops even further into the original.
     */
    private function focalZoom(string $fit): float
    {
        $focus = $fit === 'crop_focal' ? (string) $this->getAsset()->get('focus') : $fit;

        return preg_match('/\d+-\d+-([\d.]+)$/', $focus, $match) ? max(1, (float) $match[1]) : 1;
    }

    /**
     * Converts a size param string into a structured array.
     */
    public function parseParam(string $data): array
    {
        $result = [
            'srcset' => null,
            'sizes' => null,
        ];

        if (! strpos($data, '|')) {
            $result['srcset'] = $this->parseSizeData(trim($data));
        } else {
            $parts = explode('|', $data);

            $result['srcset'] = $this->parseSizeData(
                trim($parts[0]),
                $this->calcRatio(trim($parts[1]))
            );

            if (count($parts) > 2) {
                $result['sizes'] = trim($parts[2]);
            }
        }

        if (count($result['srcset']) > 1 && empty($result['sizes'])) {
            throw new PicturesqueException(
                "Invalid size value \"{$data}\": multiple comma-separated widths require a sizes value, "
                . 'e.g. "300,600 | auto | 100vw".'
            );
        }

        return $result;
    }

    /**
     * Parses a size param and shrinks every size that is larger than the original image.
     */
    private function sourceData(string $params): array
    {
        $isAuto = preg_match('/^\s*auto\s*(?::\s*(\d+)\s*)?(?=\||$)/', $params, $match) === 1;

        if ($isAuto) {
            $params = $this->autoWidths((int) ($match[1] ?? 0)) . substr($params, strlen($match[0]));
        }

        $data = $this->parseParam($params) + ['auto' => $isAuto];

        $data['srcset'] = array_map(function ($size) {
            $scale = min(1, $this->maxScale($size));

            return [
                'width' => $size['width'] * $scale,
                'height' => $size['height'] * $scale,
            ];
        }, $data['srcset']);

        return $data;
    }

    /**
     * The configured widths up to an optional maximum. The largest one comes first, because it is
     * the size of the image without any CSS.
     */
    private function autoWidths(int $max): string
    {
        return collect(config('picturesque.auto_widths'))
            ->when($max, fn ($widths) => $widths->filter(fn ($width) => $width < $max)->push($max))
            ->sortDesc()
            ->implode(',');
    }

    /**
     * Converts a string with srcset information into a structured array of sources.
     * e.g. "300,600" with ratio 0.5 -> [['width' => 300, 'height' => 150], ['width' => 600, 'height' => 300]]
     * Supports a $ratio option to calc height (if no explicit height supplied).
     */
    public function parseSizeData(string $sizeData, ?float $ratio = null): array
    {
        $sizes = explode(',', $sizeData);

        // All candidates of a srcset must share the same aspect ratio,
        // so explicit WIDTHxHEIGHT values are not allowed in comma-separated lists.
        if (count($sizes) > 1) {
            foreach ($sizes as $size) {
                if (strpos(trim($size), 'x')) {
                    throw new PicturesqueException(
                        "Invalid size value \"{$sizeData}\": explicit WIDTHxHEIGHT is not supported in comma-separated lists "
                        . 'because all srcset candidates must share the same aspect ratio. '
                        . 'Use the ratio segment instead, e.g. "300,600 | 3:1 | 100vw".'
                    );
                }
            }
        }

        return collect($sizes)
            ->map(fn ($size) => $this->parseSingleSize($size, $ratio))
            ->toArray();
    }

    private function parseSingleSize(string $sizeData, ?float $ratio = null): array
    {
        $size = trim($sizeData);

        if (strpos($size, 'x')) {
            $size = explode('x', $size);

            $width = $this->orientation === 'landscape' ? trim($size[0]) : trim($size[1]);
            $height = $this->orientation === 'portrait' ? trim($size[0]) : trim($size[1]);

            $this->ensureNumericSize($width, $sizeData);
            $this->ensureNumericSize($height, $sizeData);

            return [
                'width' => $width,
                'height' => $height,
            ];
        }

        $this->ensureNumericSize($size, $sizeData);

        $ratio = $ratio ?? (1 / $this->getAsset()->ratio());
        $calculatedValue = ((float) $size) * $ratio;

        return [
            'width' => $this->orientation === 'landscape' ? $size : $calculatedValue,
            'height' => $this->orientation === 'portrait' ? $size : $calculatedValue,
        ];
    }

    private function ensureNumericSize(string $value, string $original): void
    {
        if (is_numeric($value)) {
            return;
        }

        throw new PicturesqueException(
            "Invalid size value \"{$original}\": width and height must be numeric. "
            . 'Use a single width ("300"), explicit dimensions ("300x200"), '
            . 'width with ratio ("300|1.5:1") or comma-separated widths ("300,600 | auto | 100vw").'
        );
    }

    /**
     * Setup everything we need for Glide image generation.
     * This method simply utilises Statamics own `{{ glide }}` tag to generate image urls.
     */
    private function setupGlide(?Context $context = null)
    {
        $this->glideSource = ['src' => $this->getAsset()];
        $this->evaluateFiletype();

        if (! $context) {
            $context = new Context;
        }

        $this->glide = new Glide;
        $this->glide->method = 'index';
        $this->glide->tag = 'glide:index';
        $this->glide->isPair = false;
        $this->glide->context = $context;
        $this->glide->params = Parameters::make(
            $this->glideSource,
            $context,
        );
    }

    /**
     * The size of the `img` element's own image, which only browsers without support for the sources load.
     */
    private function fallbackSize(): array
    {
        $width = config('picturesque.min_width');

        if (! $this->breakpoints->has('default')) {
            return ['width' => min($width, $this->getAsset()->width() ?: $width)];
        }

        $size = $this->sourceData($this->breakpoints->get('default'))['srcset'][0];
        $scale = min($width / $size['width'], max(1, $this->maxScale($size)));

        return [
            'width' => (int) round($size['width'] * $scale),
            'height' => (int) round($size['height'] * $scale),
        ];
    }

    /**
     * Escapes an attribute value. Entities that are already there stay as they are.
     */
    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8', false);
    }
}
