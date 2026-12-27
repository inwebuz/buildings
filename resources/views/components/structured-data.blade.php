@props(['items'])

<script type="application/ld+json">{!! App\Support\StructuredData::script(...$items) !!}</script>
