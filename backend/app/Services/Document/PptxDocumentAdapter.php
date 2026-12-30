<?php

namespace App\Services\Document;

use PhpOffice\PhpPresentation\IOFactory;
use PhpOffice\PhpPresentation\PhpPresentation;
use PhpOffice\PhpPresentation\Shape\AutoShape;
use PhpOffice\PhpPresentation\Shape\Group;
use PhpOffice\PhpPresentation\Shape\RichText;
use PhpOffice\PhpPresentation\Shape\RichText\BreakElement;
use PhpOffice\PhpPresentation\Shape\RichText\Paragraph;
use PhpOffice\PhpPresentation\Shape\RichText\TextElement;
use PhpOffice\PhpPresentation\Shape\Table;

/**
 * PPTX adapter. Translates each text paragraph in rich-text boxes and
 * auto-shapes as a whole, then writes the translation back into the first
 * text element so fonts, colours, positioning and slide layout survive.
 */
class PptxDocumentAdapter implements DocumentAdapter
{
    protected ?PhpPresentation $presentation = null;

    /** @var array<int, array{type: string, element: object, text: string}> */
    protected array $refs = [];

    protected array $seen = [];

    public function outputExtension(): string
    {
        return 'pptx';
    }

    public function extract(string $inputPath): DocumentContent
    {
        $this->presentation = IOFactory::load($inputPath);
        $this->refs = [];
        $this->seen = [];

        for ($i = 0; $i < $this->presentation->getSlideCount(); $i++) {
            $this->collectShapes($this->presentation->getSlide($i)->getShapeCollection());
        }

        $segments = array_column($this->refs, 'text');

        return new DocumentContent($segments, implode("\n", $segments), false, $this->presentation->getSlideCount());
    }

    /**
     * @param  array<int, object>  $shapes
     */
    protected function collectShapes(array $shapes): void
    {
        foreach ($shapes as $shape) {
            if ($shape instanceof Group) {
                $this->collectShapes($shape->getShapeCollection());
            } elseif ($shape instanceof RichText) {
                $this->collectParagraphs($shape->getParagraphs());
            } elseif ($shape instanceof AutoShape) {
                $text = trim($shape->getText());

                if ($text !== '') {
                    $this->add('autoshape', $shape, $text);
                }
            } elseif ($shape instanceof Table) {
                foreach ($shape->getRows() as $row) {
                    foreach ($row->getCells() as $cell) {
                        if (method_exists($cell, 'getParagraphs')) {
                            $this->collectParagraphs($cell->getParagraphs());
                        }
                    }
                }
            }
        }
    }

    /**
     * @param  array<int, Paragraph>  $paragraphs
     */
    protected function collectParagraphs(array $paragraphs): void
    {
        foreach ($paragraphs as $paragraph) {
            $text = '';

            foreach ($paragraph->getRichTextElements() as $element) {
                if ($element instanceof BreakElement) {
                    $text .= "\n";
                } else {
                    $text .= (string) $element->getText();
                }
            }

            $text = trim($text);

            if ($text !== '') {
                $this->add('paragraph', $paragraph, $text);
            }
        }
    }

    protected function add(string $type, object $element, string $text): void
    {
        $id = spl_object_id($element);

        if (isset($this->seen[$id])) {
            return;
        }

        $this->seen[$id] = true;
        $this->refs[] = ['type' => $type, 'element' => $element, 'text' => $text];
    }

    public function write(array $translations, string $outputPath): void
    {
        if (! $this->presentation) {
            throw new \RuntimeException('PPTX adapter was not extracted before writing.');
        }

        foreach ($this->refs as $i => $ref) {
            $translation = $translations[$i] ?? $ref['text'];
            $element = $ref['element'];

            if ($ref['type'] === 'autoshape') {
                /** @var AutoShape $element */
                $element->setText($translation);

                continue;
            }

            /** @var Paragraph $element */
            $first = null;

            foreach ($element->getRichTextElements() as $child) {
                if ($child instanceof BreakElement) {
                    continue;
                }

                if ($first === null && $child instanceof TextElement) {
                    $child->setText($translation);
                    $first = $child;
                } elseif ($child instanceof TextElement) {
                    $child->setText('');
                }
            }
        }

        $writer = IOFactory::createWriter($this->presentation, 'PowerPoint2007');
        $writer->save($outputPath);
    }
}
