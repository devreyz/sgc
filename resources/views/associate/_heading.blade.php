<header class="member-heading">
    <span class="member-icon"><i class="ph-duotone {{ $headingIcon }}" aria-hidden="true"></i></span>
    <div>
        <h1>{{ $headingTitle }}</h1>
        @if(!empty($headingDescription))<p>{{ $headingDescription }}</p>@endif
    </div>
</header>
