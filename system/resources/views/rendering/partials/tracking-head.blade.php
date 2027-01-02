{{-- Consent Mode v2 and the measuring codes (D-095). Nothing at all when nothing is set. --}}
@php($tracking = app(\App\Rendering\Consent\Tracking::class)->with($waits ?? []))
@if ($tracking->active())
<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:'denied',personalization_storage:'denied',functionality_storage:'granted',security_storage:'granted',wait_for_update:500});{!! $tracking->mode() === 'advanced' ? "gtag('set','ads_data_redaction',true);gtag('set','url_passthrough',true);" : '' !!}(function(){var m=document.cookie.match(/(?:^|; )cms_consent=([^;]*)/);if(!m)return;try{var c=JSON.parse(decodeURIComponent(m[1]));if(c.v!=={{ $tracking->version() }})return;window.cmsConsent=c;gtag('consent','update',{analytics_storage:c.s?'granted':'denied',ad_storage:c.m?'granted':'denied',ad_user_data:c.m?'granted':'denied',ad_personalization:c.m?'granted':'denied',personalization_storage:c.m?'granted':'denied'});dataLayer.push({event:'cms_consent_update',cms_consent_statistics:!!c.s,cms_consent_marketing:!!c.m})}catch(e){}})();</script>
@if ($tracking->gtm() !== '')
<script type="text/plain" data-cms-consent="{{ $tracking->gtmCategory() }}">(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','{{ $tracking->gtm() }}');</script>
@endif
@if ($tracking->ga4() !== '')
@if ($tracking->mode() === 'advanced')
<script async src="https://www.googletagmanager.com/gtag/js?id={{ $tracking->ga4() }}"></script>
<script>gtag('js',new Date());gtag('config','{{ $tracking->ga4() }}'{!! ($frame ?? false) ? ',{send_page_view:false}' : '' !!});</script>
@else
<script type="text/plain" data-cms-consent="statistics" data-src="https://www.googletagmanager.com/gtag/js?id={{ $tracking->ga4() }}"></script>
<script type="text/plain" data-cms-consent="statistics">gtag('js',new Date());gtag('config','{{ $tracking->ga4() }}'{!! ($frame ?? false) ? ',{send_page_view:false}' : '' !!});</script>
@endif
@endif
@if ($tracking->pixel() !== '')
<script type="text/plain" data-cms-consent="marketing">!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('consent','grant');fbq('init','{{ $tracking->pixel() }}');{!! ($frame ?? false) ? '' : "fbq('track','PageView');" !!}</script>
@endif
@include('rendering.partials.tracking-services')
@if ($tracking->measures())
@include('rendering.partials.tracking-events')
@endif
@if (! ($frame ?? false) && app(\App\Core\Leads\LeadSources::class)->enabled())
@include('rendering.partials.lead-source')
@endif
@endif
