<?php

namespace OGame\Services\Nc;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

class MessageContent
{
    public static function params(mixed $value, string $key = ''): mixed
    {
        // 导弹报告兼容旧数组与 JSON 字符串，先解码再逐项转义，不能破坏结构。
        if ($key === 'defenses_data' && is_string($value)) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                $value = $decoded;
            }
        }
        if (is_array($value)) {
            foreach ($value as $name => $item) {
                $value[$name] = self::params($item, (string)$name);
            }
            return $value;
        }
        return is_string($value) ? htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $value;
    }

    public static function text(string $html): string
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public static function plain(string $text): array
    {
        // 纯文本的换行属于正文，转为显式节点；不能依赖 HTML 的源码空白布局。
        $nodes = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $index => $line) {
            if ($index > 0) $nodes[] = ['tag' => 'br', 'children' => []];
            if ($line !== '') $nodes[] = ['text' => $line];
        }
        return $nodes;
    }

    public static function blocks(string $html): array
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $doc->loadHTML('<?xml encoding="UTF-8"><html><body><div id="nc-message-body">' . $html . '</div></body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $root = $doc->getElementById('nc-message-body');
            return $root ? self::children($root) : [['text' => self::text($html)]];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function children(DOMNode $root): array
    {
        $nodes = [];
        foreach ($root->childNodes as $child) {
            if ($child instanceof DOMText) {
                // 表格和列表容器之间的缩进不是正文，避免产生无效的 React 文本子节点。
                if (in_array(strtolower($root->nodeName), ['table', 'thead', 'tbody', 'tfoot', 'tr', 'ul', 'ol'], true)
                    && preg_match('/^[\x09\x0A\x0C\x0D\x20]*$/D', $child->nodeValue)) continue;
                $nodes[] = ['text' => $child->nodeValue];
                continue;
            }
            if (!$child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'button', 'input', 'select', 'textarea', 'meta', 'link', 'svg', 'math'], true)) {
                continue;
            }
            $children = self::children($child);
            if ($tag === 'a') {
                $target = self::coordinateLink($child->getAttribute('href'));
                $nodes = array_merge($nodes, $target ? [['tag' => 'a', 'target' => $target, 'children' => $children]] : $children);
            } elseif (in_array($tag, ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'blockquote', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'div', 'span'], true)) {
                $node = ['tag' => $tag, 'children' => $children];
                if (in_array($tag, ['td', 'th'], true)) {
                    $node['colspan'] = max(1, min(20, (int)$child->getAttribute('colspan')));
                }
                $nodes[] = $node;
            } else {
                $nodes = array_merge($nodes, $children);
            }
        }
        return $nodes;
    }

    private static function coordinateLink(string $url): ?array
    {
        $parts = parse_url(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (!$parts || isset($parts['scheme']) && !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['host']) && strtolower($parts['host']) !== strtolower(request()->getHost())
            || !in_array($parts['path'] ?? '', ['/galaxy', '/nc/galaxy'], true)) {
            return null;
        }
        parse_str($parts['query'] ?? '', $query);
        foreach (['galaxy', 'system'] as $key) {
            if (!isset($query[$key]) || !is_scalar($query[$key]) || !ctype_digit((string)$query[$key]) || (int)$query[$key] < 1) {
                return null;
            }
        }
        return ['galaxy' => (int)$query['galaxy'], 'system' => (int)$query['system']];
    }
}
