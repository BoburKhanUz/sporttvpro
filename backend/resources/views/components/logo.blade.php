{{-- Jamoa/turnir logosi. `alt` sukutda bo'sh: nomi deyarli har doim yonida yozilgan,
     ekran o'quvchi uni ikki marta o'qimasin. --}}
@props(['src', 'size', 'alt' => '', 'eager' => false])
<img src="{{ \App\Support\LogoUrl::at($src, $size) }}" alt="{{ $alt }}" width="{{ $size }}" height="{{ $size }}"
     loading="{{ $eager ? 'eager' : 'lazy' }}" decoding="async" {{ $attributes }}>
