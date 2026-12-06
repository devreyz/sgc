@php
    $associatePortalConfig = ['page' => $memberPage, 'urls' => [$memberPage => $dataUrl]];
@endphp
<script>window.AssociatePortalConfig = @json($associatePortalConfig);</script>
<script src="{{ asset('js/associate-portal-ajax.js') }}?v={{ urlencode(config('app.version', 'dev')) }}-member-activity"></script>
