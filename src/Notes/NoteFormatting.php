<?php
declare(strict_types=1);
namespace App\Notes;

use App\Core\HttpError;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

final class NoteFormatting
{
    private const TAGS = ['b','strong','i','em','u','h2','h3','p','div','br','ul','ol','li'];

    public static function clean(mixed $value): ?string
    {
        if ($value === null || $value === '') return null;
        if (!is_string($value) || strlen($value) > 60000 || !mb_check_encoding($value, 'UTF-8')) {
            throw new HttpError(422,'Formátovaný text poznámky je příliš dlouhý nebo neplatný.');
        }

        $document = new DOMDocument();
        $document->loadHTML('<!doctype html><html><head><meta charset="UTF-8"></head><body>'.$value.'</body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $body = $document->getElementsByTagName('body')->item(0);
        $html = $body === null ? '' : self::renderChildren($body);
        if (strlen($html) > 60000) throw new HttpError(422,'Formátovaný text poznámky je příliš dlouhý.');
        return $html === '' ? null : $html;
    }

    private static function renderChildren(DOMNode $parent): string
    {
        $html = '';
        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMText) {
                $html .= htmlspecialchars($node->data, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            } elseif ($node instanceof DOMElement) {
                $tag = $node->tagName;
                if ($tag === 'br') {
                    $html .= '<br>';
                } elseif (in_array($tag,self::TAGS,true)) {
                    $html .= '<'.$tag.'>'.self::renderChildren($node).'</'.$tag.'>';
                } elseif ($tag === 'span' || $tag === 'a') {
                    $html .= self::renderChildren($node);
                }
            }
        }
        return $html;
    }
}
