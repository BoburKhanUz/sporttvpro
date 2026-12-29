{{-- GA4 / GTM. Identifikator .env dan; shakli noto'g'ri bo'lsa umuman chiqmaydi. --}}
@php
    $gtm = config('services.analytics.gtm_id');
    $ga4 = config('services.analytics.ga4_id');
@endphp
@if(is_string($gtm) && preg_match('/^GTM-[A-Z0-9]+$/', $gtm))
<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s);j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','{{ $gtm }}');</script>
{{-- elseif: ikkalasi birga har bir tashrifni ikki marta sanardi --}}
@elseif(is_string($ga4) && preg_match('/^G-[A-Z0-9]+$/', $ga4))
<script async src="https://www.googletagmanager.com/gtag/js?id={{ $ga4 }}"></script>
<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','{{ $ga4 }}');</script>
@endif
