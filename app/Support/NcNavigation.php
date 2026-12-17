<?php

namespace OGame\Support;

class NcNavigation
{
    public static function safeReturn(mixed $value): string
    {
        if (!is_string($value) || preg_match('/[\\\\\x00-\x20]/', $value)) {
            return '/nc';
        }
        $parts = parse_url($value);
        if ($parts === false || isset($parts['host']) || isset($parts['scheme'])) {
            return '/nc';
        }
        $path = $parts['path'] ?? '';
        if (!in_array($path, ['/nc', '/nc/', '/nc/buildings', '/nc/research', '/nc/shipyard', '/nc/defense', '/nc/galaxy', '/nc/messages', '/nc/highscore', '/nc/alliance', '/nc/options', '/nc/merchant', '/nc/premium', '/nc/characterclass', '/nc/chat', '/nc/rewards', '/nc/shop', '/nc/buddies', '/nc/more', '/nc/fleet', '/nc/fleet/dispatch', '/nc/fleet/templates', '/nc/simulator'], true)) {
            return '/nc';
        }
        parse_str($parts['query'] ?? '', $query);
        $params = [];
        if (isset($query['planet']) && is_scalar($query['planet']) && ctype_digit((string)$query['planet'])) {
            $params['planet'] = (string)$query['planet'];
        }
        if (isset($query['group']) && in_array($query['group'], ['resources', 'facilities', 'production'], true)) {
            $params['group'] = $query['group'];
        }
        if (in_array($path, ['/nc/buildings', '/nc/research', '/nc/shipyard', '/nc/defense'], true)
            && isset($query['object']) && is_scalar($query['object']) && ctype_digit((string)$query['object'])) {
            $params['object'] = (string)$query['object'];
        }
        if (in_array($path, ['/nc/buildings', '/nc/research', '/nc/shipyard', '/nc/defense'], true)
            && isset($query['tree']) && is_scalar($query['tree']) && ctype_digit((string)$query['tree'])) {
            $params['tree'] = (string)$query['tree'];
        }
        if (in_array($path, ['/nc/galaxy', '/nc/fleet/dispatch'], true)) {
            $keys = $path === '/nc/galaxy' ? ['galaxy', 'system'] : ['galaxy', 'system', 'position', 'type', 'mission', 'from_galaxy', 'from_system'];
            foreach ($keys as $key) {
                if (array_key_exists($key, $query)) {
                    // 非法参数保留错误标记，避免登录后悄悄变为默认目标。
                    $params[$key] = is_scalar($query[$key]) && strlen((string)$query[$key]) <= 32 ? (string)$query[$key] : 'invalid';
                }
            }
        }
        if (in_array($path, ['/nc/shop', '/nc/buddies'], true)) {
            foreach (['tab', 'q', 'playerId'] as $key) {
                if (isset($query[$key]) && is_scalar($query[$key]) && mb_strlen((string)$query[$key], 'UTF-8') <= 80) {
                    $params[$key] = (string)$query[$key];
                }
            }
        }
        if ($path === '/nc/chat') {
            foreach (['channel', 'playerId'] as $key) {
                if (isset($query[$key])) $params[$key] = is_scalar($query[$key]) && strlen((string)$query[$key]) <= 32 ? (string)$query[$key] : 'invalid';
            }
        }
        if ($path === '/nc/merchant' && isset($query['tab']) && in_array($query['tab'], ['market', 'auction', 'scrap', 'import', 'inventory'], true)) {
            $params['tab'] = $query['tab'];
        }
        if ($path === '/nc/options' && isset($query['tab']) && in_array($query['tab'], ['account', 'general', 'display', 'vacation'], true)) {
            $params['tab'] = $query['tab'];
        }
        if ($path === '/nc/simulator' && isset($query['message']) && is_scalar($query['message']) && ctype_digit((string)$query['message'])) {
            $params['message'] = (string)$query['message'];
        }
        if ($path === '/nc/messages') {
            foreach (['category', 'sub', 'unread', 'mpage', 'message'] as $key) {
                if (isset($query[$key])) $params[$key] = is_scalar($query[$key]) && strlen((string)$query[$key]) <= 40 ? (string)$query[$key] : 'invalid';
            }
        }
        if ($path === '/nc/alliance') {
            foreach (['tab', 'id', 'q', 'page', 'invite'] as $key) {
                if (isset($query[$key]) && is_scalar($query[$key]) && mb_strlen((string)$query[$key], 'UTF-8') <= 100) {
                    $params[$key] = (string)$query[$key];
                }
            }
        }
        if ($path === '/nc/highscore') {
            foreach (['category', 'type', 'q', 'page', 'target', 'own'] as $key) {
                if (isset($query[$key])) $params[$key] = is_scalar($query[$key]) && mb_strlen((string)$query[$key], 'UTF-8') <= 80 ? (string)$query[$key] : 'invalid';
            }
        }
        return $path . ($params ? '?' . http_build_query($params) : '');
    }
}
