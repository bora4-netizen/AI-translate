<?php

namespace App\Services\Document;

use PhpOffice\PhpWord\Element\AbstractContainer;
use PhpOffice\PhpWord\Element\Link;
use PhpOffice\PhpWord\Element\ListItem;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\Element\Text;
use PhpOffice\PhpWord\Element\TextBox;
use PhpOffice\PhpWord\Element\TextRun;
use PhpOffice\PhpWord\Element\Title;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use ReflectionProperty;

/**
 * DOCX adapter. Paragraphs (including headings, list items, table cells,
 * text boxes, headers and footers) are translated as a whole and written
 * back into the first text run, keeping paragraph styles, tables and layout.
 */
class DocxDocumentAdapter implements DocumentAdapter
{
    protected ?PhpWord $document = null;

    /** @var array<int, array{type: string, element: object, text: string}> */
    protected array $refs = [];

    protected array $seen = [];

    public function outputExtension(): string
    {
        return 'docx';
    }

    public function extract(string $inputPath): DocumentContent
    {
        $this->document = IOFactory::load($inputPath);
        $this->refs = [];
        $this->seen = [];

        foreach ($this->document->getSections() as $section) {
            $this->collect($section->getElements());

            foreach ($section->getHeaders() as $header) {
                $this->collect($header->getElements());
            }

            foreach ($section->getFooters() as $footer) {
                $this->collect($footer->getElements());
            }
        }

        $segments = array_column($this->refs, 'text');

        return new DocumentContent($segments, implode("\n", $segments));
    }

    /**
     * @param  array<int, object>  $elements
     */
    protected function collect(array $elements): void
    {
        foreach ($elements as $element) {
            if ($element instanceof ListItem) {
                $textObject = $element->getTextObject();

                if ($textObject instanceof Text) {
                    $this->add('text', $textObject, (string) $textObject->getText());
                } elseif ($textObject instanceof TextRun) {
                    $this->addTextRun($textObject);
                }
            } elseif ($element instanceof Text) {
                $this->add('text', $element, (string) $element->getText());
            } elseif ($element instanceof TextRun) {
                $this->addTextRun($element);
            } elseif ($element instanceof Title) {
                $inner = $element->getText();

                if (is_string($inner)) {
                    $this->add('title', $element, $inner);
                } elseif ($inner instanceof TextRun) {
                    $this->addTextRun($inner);
                }
            } elseif ($element instanceof Link) {
                $this->add('link', $element, $element->getText());
            } elseif ($element instanceof Table) {
                foreach ($element->getRows() as $row) {
                    foreach ($row->getCells() as $cell) {
                        $this->collect($cell->getElements());
                    }
                }
            } elseif ($element instanceof TextBox || $element instanceof AbstractContainer) {
                if (method_exists($element, 'getElements')) {
                    $this->collect($element->getElements());
                }
            }
        }
    }

    protected function addTextRun(TextRun $run): void
    {
        $this->add('textrun', $run, $run->getText());
    }

    protected function add(string $type, object $element, string $text): void
    {
        $id = spl_object_id($element);

        if (isset($this->seen[$id])) {
            return;
        }

        if (trim($text) === '') {
            return;
        }

        $this->seen[$id] = true;
        $this->refs[] = ['type' => $type, 'element' => $element, 'text' => trim($text)];
    }

    public function write(array $translations, string $outputPath): void
    {
        if (! $this->document) {
            throw new \RuntimeException('DOCX adapter was not extracted before writing.');
        }

        foreach ($this->refs as $i => $ref) {
            $translation = $translations[$i] ?? $ref['text'];
            $element = $ref['element'];

            switch ($ref['type']) {
                case 'text':
                    /** @var Text $element */
                    $element->setText($translation);
                    break;

                case 'textrun':
                    /** @var TextRun $element */
                    $first = null;

                    foreach ($element->getElements() as $child) {
                        if ($child instanceof Text) {
                            if ($first === null) {
                                $child->setText($translation);
                                $first = $child;
                            } else {
                                $child->setText('');
                            }
                        }
                    }
                    break;

                case 'title':
                case 'link':
                    $property = new ReflectionProperty($element, 'text');
                    $current = $property->getValue($element);

                    if (is_string($current)) {
                        $property->setValue($element, $translation);
                    }
                    break;
            }
        }

        $writer = IOFactory::createWriter($this->document, 'Word2007');
        $writer->save($outputPath);
    }
}
