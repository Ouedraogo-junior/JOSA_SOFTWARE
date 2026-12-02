<?php

namespace App\Modules\Documents\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Nettoie le texte d'une lettre modifiée dans l'éditeur : seules les balises de mise en forme
 * simples sont gardées (gras, listes, tableaux…), sans script ni style ni lien.
 */
class HtmlSanitizer
{
    private const TAGS = ['p', 'br', 'b', 'strong', 'i', 'em', 'u', 'ol', 'ul', 'li', 'h1', 'h2', 'h3', 'span', 'div',
        'table', 'thead', 'tbody', 'tr', 'td', 'th', 'q', 'sup', 'sub'];

    private const ATTRIBUTES = ['class', 'colspan', 'rowspan'];

    public static function clean(string $html): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        $root = $doc->getElementById('root');
        self::walk($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out);
    }

    private static function walk(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'img', 'link', 'meta'], true)) {
                    $node->removeChild($child);

                    continue;
                }
                self::walk($child);
                if (! in_array($tag, self::TAGS, true)) {
                    // Balise inconnue : on garde son contenu.
                    while ($child->firstChild) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);

                    continue;
                }
                foreach (iterator_to_array($child->attributes) as $attr) {
                    $value = $attr->value;
                    $allowed = in_array($attr->name, self::ATTRIBUTES, true)
                        && ($attr->name !== 'class' || preg_match('/^[a-z0-9 _-]*$/i', $value))
                        && ($attr->name === 'class' || ctype_digit($value));
                    if (! $allowed) {
                        $child->removeAttribute($attr->name);
                    }
                }
            } elseif ($child->nodeType === XML_COMMENT_NODE) {
                $node->removeChild($child);
            }
        }
    }
}
