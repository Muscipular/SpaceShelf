<?php

namespace OGame\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class NcApi
{
    public function handle(Request $request, Closure $next): Response
    {
        // 异常同样返回 JSON，不能把登录页送给客户端。
        $request->headers->set('Accept', 'application/json');
        // 原版可以在另一标签页切换账号，先拒绝旧页面的写入，而不是等到星球校验失败。
        if ($request->user() && $request->header('X-NC-User') !== null
            && (string)$request->header('X-NC-User') !== (string)$request->user()->id) {
            return response()->json(['code' => 'session_changed', 'message' => __('nc.sessionExpired')], 409)
                ->header('Cache-Control', 'no-store, private');
        }
        if ($request->header('X-NC-Locale') !== null && $request->header('X-NC-Locale') !== app()->getLocale()) {
            return response()->json(['code' => 'locale_changed', 'message' => __('nc.changed')], 409)
                ->header('Cache-Control', 'no-store, private');
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
