@props(['photos', 'visit', 'greenhouse'])

@if ($photos->isNotEmpty())
    <ul class="mt-3 flex flex-wrap gap-2" aria-label="عکس‌ها">
        @foreach ($photos as $photo)
            <li>
                <a href="{{ route('visits.photos.show', [$greenhouse, $visit, $photo]) }}" target="_blank" rel="noopener" aria-label="باز کردن عکس {{ $loop->iteration }}" class="block rounded-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-green-700">
                    <img src="{{ route('visits.photos.show', [$greenhouse, $visit, $photo]) }}" alt="" width="80" height="64" loading="lazy" decoding="async" fetchpriority="low" class="h-16 w-20 rounded-lg bg-gray-100 object-cover">
                </a>
            </li>
        @endforeach
    </ul>
@endif
