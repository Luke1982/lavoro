<?php

namespace App\Domain\Rme\Webreb;

use DOMDocument;
use DOMElement;
use DOMXPath;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\Psr7\Utils;

/**
 * One WEBREB screen, read the way a person reads it: by the words on it. WEBREB
 * has no documented interface for programs, only the screens of its manual, so
 * links are found by their text and form fields by the label beside them, never
 * by a name guessed in advance.
 */
final class Page
{
    private DOMXPath $xpath;

    public function __construct(public readonly string $url, public readonly string $html)
    {
        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();

        $this->xpath = new DOMXPath($document);
    }

    /** The address of the first link whose text contains $text, case ignored. */
    public function link(string $text): ?string
    {
        foreach ($this->xpath->query('//a[@href]') as $anchor) {
            if (stripos(self::squash($anchor->textContent), $text) !== false) {
                return $this->absolute($anchor->getAttribute('href'));
            }
        }

        return null;
    }

    /** The address of the link whose text is exactly $text. */
    public function exactLink(string $text): ?string
    {
        foreach ($this->xpath->query('//a[@href]') as $anchor) {
            if (strcasecmp(self::squash($anchor->textContent), $text) === 0) {
                return $this->absolute($anchor->getAttribute('href'));
            }
        }

        return null;
    }

    /**
     * The first form, or the first one holding an input of $type.
     *
     * @return array{action: string, method: string, fields: array<string, string>, labelled: array<string, string>, file: ?string}|null
     */
    public function form(?string $with_input_type = null): ?array
    {
        foreach ($this->xpath->query('//form') as $form) {
            $file = $this->xpath->query('.//input[@type="file"]', $form)->item(0);

            if ($with_input_type === 'file' && $file === null) {
                continue;
            }

            return [
                'action' => $this->absolute($form->getAttribute('action') ?: $this->url),
                'method' => strtoupper($form->getAttribute('method') ?: 'GET'),
                'fields' => $this->fields($form),
                'labelled' => $this->labelled($form),
                'file' => $file instanceof DOMElement ? $file->getAttribute('name') : null,
            ];
        }

        return null;
    }

    /**
     * The rows of the first table with a header row, each keyed by its header text
     * in lower case; the link in a row comes along as 'href'.
     *
     * @return array<int, array<string, string>>
     */
    public function rows(): array
    {
        foreach ($this->xpath->query('//table') as $table) {
            $headers = null;
            $rows = [];

            foreach ($this->xpath->query('.//tr', $table) as $row) {
                $cells = array_map(fn ($cell) => self::squash($cell->textContent), iterator_to_array($this->xpath->query('./th|./td', $row)));

                if ($headers === null) {
                    if (in_array('bestand', array_map('strtolower', $cells), true) || in_array('bestandsnaam', array_map('strtolower', $cells), true)) {
                        $headers = array_map('strtolower', $cells);
                    }

                    continue;
                }

                if (count($cells) !== count($headers)) {
                    continue;
                }

                $values = array_combine($headers, $cells);
                $anchor = $this->xpath->query('.//a[@href]', $row)->item(0);
                $values['href'] = $anchor instanceof DOMElement ? $this->absolute($anchor->getAttribute('href')) : '';
                $rows[] = $values;
            }

            if ($headers !== null) {
                return $rows;
            }
        }

        return [];
    }

    public function text(): string
    {
        return self::squash($this->xpath->query('//body')->item(0)?->textContent ?? strip_tags($this->html));
    }

    public function says(string $words): bool
    {
        return stripos($this->text(), $words) !== false;
    }

    /** @return array<string, string> */
    private function fields(DOMElement $form): array
    {
        $fields = [];

        foreach ($this->xpath->query('.//input[@name]|.//select[@name]|.//textarea[@name]', $form) as $input) {
            $type = strtolower($input->getAttribute('type'));

            if (in_array($type, ['file', 'button', 'reset', 'image'], true)) {
                continue;
            }

            if ($type === 'submit' && isset($fields[$input->getAttribute('name')])) {
                continue;
            }

            $fields[$input->getAttribute('name')] = $input->getAttribute('value');
        }

        return $fields;
    }

    /**
     * Field names by the label beside them, lower case and without the asterisk of a
     * required field: 'proc-ident' => 'procident'. A <label for> counts first, then
     * the text in the cell before the input, as the WEBREB screens lay it out.
     *
     * @return array<string, string>
     */
    private function labelled(DOMElement $form): array
    {
        $labelled = [];

        foreach ($this->xpath->query('.//input[@name]|.//select[@name]|.//textarea[@name]', $form) as $input) {
            $label = null;
            $id = $input->getAttribute('id');

            if ($id !== '') {
                $label = $this->xpath->query('//label[@for="' . $id . '"]')->item(0)?->textContent;
            }

            $label ??= $this->xpath->query('./ancestor::td[1]/preceding-sibling::td[1]', $input)->item(0)?->textContent;
            $label ??= $this->xpath->query('./preceding-sibling::text()[1]', $input)->item(0)?->textContent;

            if ($label !== null) {
                $labelled[self::labelKey($label)] = $input->getAttribute('name');
            }
        }

        return $labelled;
    }

    public static function labelKey(string $label): string
    {
        return strtolower(preg_replace('/[^A-Za-z0-9]/', '', $label));
    }

    private function absolute(string $href): string
    {
        return (string) UriResolver::resolve(Utils::uriFor($this->url), Utils::uriFor(html_entity_decode($href)));
    }

    private static function squash(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text));
    }
}
