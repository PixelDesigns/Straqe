<?php

declare(strict_types=1);

namespace App\Media\Uploads;

use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Keeps the drawing and drops everything that could run or load something:
 * scripts, event handlers, animations, foreign content and outside links.
 * Only known elements and attributes stay (spec 10).
 */
final class SvgCleaner
{
    private const string SVG_NS = 'http://www.w3.org/2000/svg';

    private const string XLINK_NS = 'http://www.w3.org/1999/xlink';

    private const array ELEMENTS = [
        'svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc', 'metadata', 'switch',
        'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
        'text', 'tspan', 'textpath',
        'lineargradient', 'radialgradient', 'stop', 'pattern', 'clippath', 'mask', 'marker', 'image', 'style',
        'filter', 'feblend', 'fecolormatrix', 'fecomponenttransfer', 'fecomposite', 'feconvolvematrix',
        'fediffuselighting', 'fedisplacementmap', 'fedistantlight', 'fedropshadow', 'feflood', 'fefunca',
        'fefuncb', 'fefuncg', 'fefuncr', 'fegaussianblur', 'femerge', 'femergenode', 'femorphology',
        'feoffset', 'fepointlight', 'fespecularlighting', 'fespotlight', 'fetile', 'feturbulence',
    ];

    private const array ATTRIBUTES = [
        'id', 'class', 'style', 'lang', 'tabindex', 'role', 'aria-label', 'aria-hidden', 'aria-labelledby', 'aria-describedby',
        'xmlns', 'version', 'viewbox', 'preserveaspectratio', 'width', 'height', 'x', 'y', 'x1', 'x2', 'y1', 'y2',
        'cx', 'cy', 'r', 'rx', 'ry', 'fx', 'fy', 'fr', 'd', 'points', 'pathlength', 'transform', 'href',
        'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-opacity', 'stroke-linecap', 'stroke-linejoin',
        'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'opacity', 'color', 'display', 'visibility', 'overflow',
        'clip-path', 'clip-rule', 'clippathunits', 'mask', 'maskunits', 'maskcontentunits', 'filter', 'filterunits',
        'primitiveunits', 'marker-start', 'marker-mid', 'marker-end', 'markerwidth', 'markerheight', 'markerunits',
        'refx', 'refy', 'orient', 'gradientunits', 'gradienttransform', 'spreadmethod', 'offset', 'stop-color', 'stop-opacity',
        'patternunits', 'patterncontentunits', 'patterntransform', 'font-family', 'font-size', 'font-weight', 'font-style',
        'font-variant', 'text-anchor', 'dominant-baseline', 'alignment-baseline', 'baseline-shift', 'letter-spacing',
        'word-spacing', 'text-decoration', 'writing-mode', 'dx', 'dy', 'rotate', 'textlength', 'lengthadjust', 'startoffset',
        'method', 'spacing', 'side', 'mix-blend-mode', 'isolation', 'vector-effect', 'shape-rendering', 'text-rendering',
        'image-rendering', 'color-interpolation', 'color-interpolation-filters', 'flood-color', 'flood-opacity',
        'lighting-color', 'in', 'in2', 'result', 'mode', 'type', 'values', 'operator', 'k1', 'k2', 'k3', 'k4',
        'stddeviation', 'edgemode', 'kernelmatrix', 'order', 'divisor', 'bias', 'targetx', 'targety', 'preservealpha',
        'surfacescale', 'diffuseconstant', 'specularconstant', 'specularexponent', 'kernelunitlength', 'scale',
        'xchannelselector', 'ychannelselector', 'radius', 'basefrequency', 'numoctaves', 'seed', 'stitchtiles',
        'azimuth', 'elevation', 'z', 'pointsatx', 'pointsaty', 'pointsatz', 'limitingconeangle', 'tablevalues',
        'slope', 'intercept', 'amplitude', 'exponent', 'requiredfeatures', 'systemlanguage', 'xml:space',
    ];

    /** Data URLs of these may stay in <image>, anything else could load a page. */
    private const string SAFE_DATA_URL = '#^data:image/(png|jpe?g|gif|webp);base64,[a-z0-9+/=\s]+$#i';

    /** Returns the cleaned SVG, or null when it is not an SVG at all. */
    public function clean(string $svg): ?string
    {
        // Drawing programs (Affinity, Illustrator) begin the file with the standard document type. It is
        // taken out, never read; one with declarations of its own ([ … ]) stays, and is refused below.
        $svg = (string) preg_replace('/\A([^<]*(?:<\?xml[^<>]*\?>)?[^<]*)<!DOCTYPE\s+svg(?:\s+(?:PUBLIC\s+"[^"<>\[\]]*"|SYSTEM)\s+"[^"<>\[\]]*")?\s*>/i', '$1', $svg, 1);

        // Entities can blow up in memory or read local files.
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $svg) === 1) {
            return null;
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($svg, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->documentElement;

        if (! $loaded || $root === null || strtolower($root->localName ?? '') !== 'svg') {
            return null;
        }

        $this->cleanElement($root);
        $clean = $document->saveXML($root);

        return $clean === false ? null : '<?xml version="1.0" encoding="UTF-8"?>'."\n".$clean."\n";
    }

    private function cleanElement(DOMElement $element): void
    {
        foreach (iterator_to_array($element->attributes ?? []) as $attribute) {
            if (! $this->isSafeAttribute($element, $attribute)) {
                $element->removeAttributeNode($attribute);
            }
        }

        foreach (iterator_to_array($element->childNodes) as $child) {
            $this->cleanNode($element, $child);
        }

        if (strtolower($element->localName ?? '') === 'style' && ! $this->isSafeCss($element->textContent)) {
            $element->parentNode?->removeChild($element);
        }
    }

    private function cleanNode(DOMElement $parent, DOMNode $node): void
    {
        if ($node instanceof DOMElement) {
            $name = strtolower($node->localName ?? '');
            $known = in_array($node->namespaceURI, [self::SVG_NS, null], true) && in_array($name, self::ELEMENTS, true);

            if ($known) {
                $this->cleanElement($node);
            } else {
                $parent->removeChild($node);
            }

            return;
        }

        // Text and CDATA stay (style is checked as a whole), the rest goes:
        // comments, processing instructions, entity references.
        if (! in_array($node->nodeType, [XML_TEXT_NODE, XML_CDATA_SECTION_NODE], true)) {
            $parent->removeChild($node);
        }
    }

    private function isSafeAttribute(DOMElement $element, DOMAttr $attribute): bool
    {
        $name = strtolower($attribute->localName ?? '');
        $namespace = $attribute->namespaceURI;
        $value = trim($attribute->value);

        if ($namespace === self::XLINK_NS && $name === 'href') {
            $name = 'href';
        } elseif ($namespace === 'http://www.w3.org/XML/1998/namespace') {
            $name = 'xml:'.$name;
        } elseif ($namespace !== null && $namespace !== '') {
            return false;
        }

        if (! in_array($name, self::ATTRIBUTES, true)) {
            return false;
        }

        if ($name === 'href') {
            return str_starts_with($value, '#')
                || (strtolower($element->localName ?? '') === 'image' && preg_match(self::SAFE_DATA_URL, $value) === 1);
        }

        return $this->isSafeCss($value);
    }

    /** Styles may point inside the drawing, but never load anything from outside. */
    private function isSafeCss(string $css): bool
    {
        $css = strtolower((string) preg_replace('/\\\\|\/\*.*?\*\//s', '', $css));

        if (str_contains($css, '@import') || str_contains($css, 'expression(') || str_contains($css, 'javascript:')) {
            return false;
        }

        preg_match_all('/url\(\s*([\'"]?)(.*?)\1\s*\)/', $css, $matches);

        foreach ($matches[2] as $target) {
            if (! str_starts_with(trim($target), '#')) {
                return false;
            }
        }

        return true;
    }
}
