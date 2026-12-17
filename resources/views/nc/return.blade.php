@if(session()->has('nc_return') || request()->has('nc_return'))
    <a id="nc-return-link" href="{{ \OGame\Support\NcNavigation::safeReturn(request()->query('nc_return', session('nc_return'))) }}"
       style="position:fixed;bottom:16px;left:16px;z-index:100000;padding:10px 16px;background:#182329;color:#a9efcc;border:1px solid #497963;border-radius:8px;font:14px sans-serif;text-decoration:none">
        {{ __('nc.backToNc') }}
    </a>
    <script>
    (function () {
        // 返回位置按标签页保存，避免另一原版标签页覆盖会话中的返回星球。
        var link = document.getElementById('nc-return-link');
        var supplied = {{ Illuminate\Support\Js::from(request()->has('nc_return') ? \OGame\Support\NcNavigation::safeReturn(request()->query('nc_return')) : null) }};
        try {
            if (supplied) sessionStorage.setItem('spaceshelf:nc-return', supplied);
            var saved = sessionStorage.getItem('spaceshelf:nc-return');
            if (!saved) return;
            var url = new URL(saved, location.origin);
            if (url.origin === location.origin && ['/nc', '/nc/', '/nc/buildings', '/nc/research', '/nc/more', '/nc/fleet', '/nc/fleet/dispatch'].indexOf(url.pathname) >= 0) {
                link.href = url.pathname + url.search;
            }
        } catch (_) { /* 存储不可用时使用服务端校验过的返回地址。 */ }
    })();
    </script>
@endif
@if(in_array(request()->query('nc_open'), ['rockets', 'techtree'], true))
<script>
(function () {
    var selector = {{ Illuminate\Support\Js::from(request()->query('nc_open') === 'rockets' ? '#technologydetails a.rockets.overlay' : 'a.overlay[href*="/ajax/techtree"][href*="open=all"]') }};
    var opened = false;
    function openPanel() {
        var link = document.querySelector(selector);
        if (link && !opened) {
            opened = true;
            observer.disconnect();
            link.click();
        }
    }
    var observer = new MutationObserver(openPanel);
    observer.observe(document.body, {childList: true, subtree: true});
    window.addEventListener('load', openPanel, {once: true});
    setTimeout(openPanel, 500);
    setTimeout(function () { observer.disconnect(); }, 15000);
})();
</script>
@endif
