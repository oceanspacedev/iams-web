@php
    $kopName = $entityName ?? 'INTERNAL AUDIT MANAGEMENT SYSTEM';
    $kopAddress = $entityAddress ?? null;
    $kopPhone = $entityPhone ?? null;
    $kopLogo = $logoDataUri ?? null;
@endphp

<div class="kop-wrap">
    <div class="kop-inner">
        <table class="kop-table">
            <tr>
                @if($kopLogo)
                    <td style="width: 18%; text-align: left;">
                        <img src="{{ $kopLogo }}" class="kop-logo" alt="Logo {{ $kopName }}">
                    </td>
                    <td style="width: 64%; text-align: center;">
                        <div class="kop-name">{{ $kopName }}</div>
                        @if($kopAddress)
                            <div class="kop-detail">{{ $kopAddress }}</div>
                        @endif
                        @if($kopPhone)
                            <div class="kop-detail">No. Telp. {{ $kopPhone }}</div>
                        @endif
                    </td>
                    <td style="width: 18%;"></td>
                @else
                    <td style="text-align: center;">
                        <div class="kop-name">{{ $kopName }}</div>
                        @if($kopAddress)
                            <div class="kop-detail">{{ $kopAddress }}</div>
                        @endif
                        @if($kopPhone)
                            <div class="kop-detail">No. Telp. {{ $kopPhone }}</div>
                        @endif
                    </td>
                @endif
            </tr>
        </table>
    </div>
</div>
