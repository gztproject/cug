<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Rig\Sealed;

/**
 * Reads the description of a rig out of an MVR file (My Virtual Rig, DIN SPEC 15801): which
 * fixtures there are, where they hang, and boxes in the place of everything else.
 *
 * This runs in a process of its own that can't reach anything but the file, see App\Rig\RigReader.
 */
final class SceneReader
{
    private const string SCENE = 'GeneralSceneDescription.xml';
    private const int MAX_SCENE = 24 * 1024 * 1024;
    private const int MAX_MODEL = 64 * 1024 * 1024;
    private const int MAX_FIXTURES = 5000;
    private const int MAX_SHAPES = 5000;
    private const int MAX_TEXT = 120;
    private const array SHAPES = ['SceneObject' => 'object', 'Truss' => 'truss', 'Support' => 'support', 'VideoScreen' => 'screen', 'Projector' => 'projector'];

    /** @var list<array<string, mixed>> */
    private array $fixtures = [];
    /** @var list<array<string, mixed>> */
    private array $shapes = [];
    /** @var array<string, \DOMElement> */
    private array $symbols = [];
    /** @var array<string, string> names of hanging positions */
    private array $positions = [];
    /** @var array<string, ?array{float, float, float, float, float, float}> */
    private array $boxes = [];
    private int $withoutBox = 0;
    private int $resolved = 0;

    private function __construct(private readonly Archive $archive)
    {
    }

    /** @return array<string, mixed> */
    public static function read(string $path): array
    {
        return new self(new Archive($path))->scene();
    }

    /** @return array<string, mixed> */
    private function scene(): array
    {
        $xml = $this->archive->read($this->archive->find(self::SCENE) ?? throw Refused::notARig(), self::MAX_SCENE);
        // Some programs leave a zero at the end. Without zeros nothing can hide in another encoding either.
        $xml = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]+/', '', $xml);
        if (false !== stripos($xml, '<!DOCTYPE') || false !== stripos($xml, '<!ENTITY')) {
            throw Refused::notARig();
        }
        $document = new \DOMDocument();
        if ('' === $xml || !@$document->loadXML($xml, \LIBXML_NONET | \LIBXML_NOERROR | \LIBXML_NOWARNING | \LIBXML_COMPACT)) {
            throw Refused::notARig();
        }
        $root = $document->documentElement;
        $scene = null === $root || 'GeneralSceneDescription' !== $root->localName ? null : self::child($root, 'Scene');
        if (null === $root || null === $scene) {
            throw Refused::notARig();
        }
        foreach (self::children(self::child($scene, 'AUXData')) as $element) {
            $id = strtolower($element->getAttribute('uuid'));
            if ('Symdef' === $element->localName) {
                $this->symbols[$id] = $element;
            } elseif ('Position' === $element->localName) {
                $this->positions[$id] = self::text($element->getAttribute('name'));
            }
        }
        foreach (self::children(self::child($scene, 'Layers')) as $layer) {
            $this->walk($layer, Matrix::fromText(self::value($layer, 'Matrix')), self::text($layer->getAttribute('name')), 0);
        }

        return [
            'version' => self::text($root->getAttribute('verMajor').'.'.$root->getAttribute('verMinor')),
            'provider' => self::text($root->getAttribute('provider')),
            'fixtures' => $this->fixtures,
            'shapes' => $this->shapes,
            'without_box' => $this->withoutBox,
        ];
    }

    private function walk(\DOMElement $parent, Matrix $place, string $layer, int $depth): void
    {
        if ($depth > 60) {
            return;
        }
        foreach (self::children(self::child($parent, 'ChildList')) as $element) {
            $at = Matrix::fromText(self::value($element, 'Matrix'))->in($place);
            if ('Fixture' === $element->localName) {
                $this->fixture($element, $at, $layer);
            } elseif (isset(self::SHAPES[$element->localName])) {
                $this->geometries(self::child($element, 'Geometries'), $at, ['kind' => self::SHAPES[$element->localName], 'name' => self::text($element->getAttribute('name')), 'layer' => $layer], 0);
            }
            $this->walk($element, $at, $layer, $depth + 1);
        }
    }

    private function fixture(\DOMElement $element, Matrix $place, string $layer): void
    {
        if (\count($this->fixtures) >= self::MAX_FIXTURES) {
            throw Refused::tooLarge();
        }
        $id = self::value($element, 'FixtureID') ?? '';
        foreach (['FixtureIDNumeric', 'CustomId'] as $other) {
            if ('' === $id || '0' === $id) {
                $id = self::value($element, $other) ?? '';
            }
        }
        $this->fixtures[] = [
            'id' => '0' === $id ? '' : self::text($id),
            'name' => self::text($element->getAttribute('name')),
            'type' => self::text((string) preg_replace('/\.gdtf$/i', '', self::value($element, 'GDTFSpec') ?? '')),
            'mode' => self::text(self::value($element, 'GDTFMode') ?? ''),
            'layer' => $layer,
            'position' => $this->positions[strtolower(self::value($element, 'Position') ?? '')] ?? '',
            'at' => self::rounded($place->place(0, 0, 0)),
            // Down is where a fixture shines that hangs without being turned.
            'beam' => array_map(static fn (float $value): float => round($value, 3), $place->turn(0, 0, -1)),
            'addresses' => $this->addresses($element),
        ];
    }

    /** @return list<array{int, int}> universe and address. Several, when a fixture has more than one. */
    private function addresses(\DOMElement $fixture): array
    {
        $addresses = [];
        foreach (self::children(self::child($fixture, 'Addresses')) as $element) {
            $text = trim($element->textContent);
            if ('Address' !== $element->localName || \count($addresses) >= 32) {
                continue;
            }
            if (1 === preg_match('/^(\d{1,5})\.(\d{1,3})$/D', $text, $found)) {
                $address = [(int) $found[1], (int) $found[2]];
            } elseif (1 === preg_match('/^\d{1,9}$/D', $text)) {
                // One running number over all universes, where 513 is the first channel of the second.
                $address = [intdiv((int) $text - 1, 512) + 1, ((int) $text - 1) % 512 + 1];
            } else {
                continue;
            }
            if ('0' !== $text && $address[0] >= 1 && $address[0] <= 63_999 && $address[1] >= 1 && $address[1] <= 512) {
                $addresses[] = $address;
            }
        }

        return $addresses;
    }

    /** @param array<string, string> $about */
    private function geometries(?\DOMElement $list, Matrix $place, array $about, int $depth): void
    {
        foreach (self::children($list) as $element) {
            // A symbol may stand for symbols, and those for more: few lines can mean very many boxes.
            if ($depth > 8 || ++$this->resolved > 4 * self::MAX_SHAPES) {
                return;
            }
            $at = Matrix::fromText(self::value($element, 'Matrix'))->in($place);
            if ('Symbol' === $element->localName) {
                $symbol = $this->symbols[strtolower($element->getAttribute('symdef'))] ?? null;
                $this->geometries(null === $symbol ? null : self::child($symbol, 'ChildList'), $at, $about, $depth + 1);
            } elseif ('Geometry3D' === $element->localName) {
                $box = $this->box($element->getAttribute('fileName'));
                if (null === $box || \count($this->shapes) >= self::MAX_SHAPES) {
                    ++$this->withoutBox;
                    continue;
                }
                $corners = [];
                foreach ([0, 3] as $x) {
                    foreach ([1, 4] as $y) {
                        foreach ([2, 5] as $z) {
                            $corners[] = self::rounded($at->place($box[$x], $box[$y], $box[$z]));
                        }
                    }
                }
                $this->shapes[] = [...$about, 'corners' => $corners];
            }
        }
    }

    /** @return ?array{float, float, float, float, float, float} */
    private function box(string $file): ?array
    {
        if (!\array_key_exists($file, $this->boxes)) {
            $this->boxes[$file] = null;
            $name = $this->archive->find($file, $file.'.3ds', $file.'.glb');
            if (null !== $name) {
                try {
                    $start = str_ends_with($name, '.glb') ? $this->archive->read($name, self::MAX_MODEL, 20) : '';
                    $this->boxes[$file] = Model::boxOf($this->archive->read($name, self::MAX_MODEL, '' === $start ? null : Model::descriptionLength($start)));
                } catch (Refused) {
                    // One model that can't be read is left out. The rig is still worth showing.
                }
            }
        }

        return $this->boxes[$file];
    }

    private static function child(\DOMElement $element, string $name): ?\DOMElement
    {
        return array_find(self::children($element), static fn (\DOMElement $child): bool => $child->localName === $name);
    }

    private static function value(\DOMElement $element, string $name): ?string
    {
        $child = self::child($element, $name);

        return null === $child ? null : trim($child->textContent);
    }

    /** @return list<\DOMElement> */
    private static function children(?\DOMElement $element): array
    {
        $children = [];
        for ($child = $element?->firstElementChild; null !== $child; $child = $child->nextElementSibling) {
            $children[] = $child;
        }

        return $children;
    }

    private static function text(string $text): string
    {
        return mb_substr(trim((string) preg_replace('/[\p{Cc}\s]+/u', ' ', mb_scrub($text, 'UTF-8'))), 0, self::MAX_TEXT);
    }

    /**
     * @param array{float, float, float} $place
     *
     * @return array{int, int, int}
     */
    private static function rounded(array $place): array
    {
        return [(int) round($place[0]), (int) round($place[1]), (int) round($place[2])];
    }
}
