{{-- The unseen page of MeasureController: the codes the visitor agreed to, waiting for what the page around it hands over. --}}
<!DOCTYPE html>
<html>
    <head>
        <meta charset="utf-8">
        <meta name="robots" content="noindex">
        <title>–</title>
        @include('rendering.partials.tracking-head', ['frame' => true])
    </head>
    <body>
        <script>(function(c){if(!c)return;document.querySelectorAll('script[type="text/plain"][data-cms-consent]').forEach(function(o){var k=o.getAttribute('data-cms-consent');if(!((k==='statistics'&&c.s)||(k==='marketing'&&c.m)||(k==='any'&&(c.s||c.m))))return;var n=document.createElement('script');if(o.getAttribute('data-src')){n.src=o.getAttribute('data-src');n.async=true}else{n.text=o.text}o.parentNode.replaceChild(n,o)})})(window.cmsConsent)</script>
    </body>
</html>
