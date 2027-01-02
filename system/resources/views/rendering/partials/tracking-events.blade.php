{{-- Purchases and sent forms, told to each measuring code once the visitor agreed to it (D-146). A page or a script pushes to cmsEvents: {name:'purchase', id, value, currency, tax, shipping, coupon, items} or {name:'lead', form}. The same purchase is told only once from a browser. --}}
<script>(function(q){var l=[],K='cms_measured';function known(k){try{var a=JSON.parse(localStorage.getItem(K)||'[]');if(a.indexOf(k)>=0)return true;a.push(k);localStorage.setItem(K,JSON.stringify(a.slice(-30)))}catch(e){}return false}function tell(x,e){if(e.id&&known(x[0]+':'+e.name+':'+e.id))return;x[1](e)}window.cmsEvents={push:function(e){q.push(e);l.forEach(function(x){tell(x,e)})},listen:function(n,f){var x=[n,f];l.push(x);q.forEach(function(e){tell(x,e)})}}})(window.cmsEvents||[]);function cmsPurchase(e){return{transaction_id:e.id,value:e.value,currency:e.currency,tax:e.tax,shipping:e.shipping,coupon:e.coupon||undefined,items:e.items.map(function(i){return{item_id:i.id,item_name:i.name,item_variant:i.variant||undefined,price:i.price,quantity:i.quantity}})}}</script>
@if ($tracking->ga4() !== '')
<script type="text/plain" data-cms-consent="statistics">cmsEvents.listen('ga4',function(e){if(e.name==='purchase'){var d=cmsPurchase(e);d.send_to='{{ $tracking->ga4() }}';gtag('event','purchase',d)}else if(e.name==='lead')gtag('event','generate_lead',{form_name:e.form,send_to:'{{ $tracking->ga4() }}'})});</script>
@endif
@if ($tracking->gtm() !== '')
<script type="text/plain" data-cms-consent="{{ $tracking->gtmCategory() }}">cmsEvents.listen('gtm',function(e){if(e.name==='purchase'){dataLayer.push({ecommerce:null});dataLayer.push({event:'purchase',ecommerce:cmsPurchase(e)})}else if(e.name==='lead')dataLayer.push({event:'generate_lead',form_name:e.form})});</script>
@endif
@if ($tracking->pixel() !== '')
<script type="text/plain" data-cms-consent="marketing">cmsEvents.listen('pixel',function(e){if(e.name==='purchase')fbq('track','Purchase',{value:e.value,currency:e.currency,content_type:'product',content_ids:e.items.map(function(i){return i.id}),contents:e.items.map(function(i){return{id:i.id,quantity:i.quantity}}),num_items:e.items.reduce(function(n,i){return n+i.quantity},0)},{eventID:'purchase-'+e.id});else if(e.name==='lead')fbq('track','Lead',{content_name:e.form})});</script>
@endif
@if (isset($tracking->services()['tiktok']))
<script type="text/plain" data-cms-consent="marketing">cmsEvents.listen('tiktok',function(e){if(e.name==='purchase')ttq.track('Purchase',{value:e.value,currency:e.currency,content_type:'product',contents:e.items.map(function(i){return{content_id:String(i.id),content_name:i.name,price:i.price,quantity:i.quantity}})},{event_id:'purchase-'+e.id});else if(e.name==='lead')ttq.track('SubmitForm',{description:e.form})});</script>
@endif
