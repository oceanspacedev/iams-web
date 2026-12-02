@php
    $metaNotes = array_filter([
        !empty($item['sop_code']) ? 'SOP: ' . $item['sop_code'] : null,
        ($item['loss_amount'] ?? 0) > 0 ? 'NBH: ' . $formatRp($item['loss_amount']) : null,
        ($item['surplus_amount'] ?? 0) > 0 ? 'NBL: ' . $formatRp($item['surplus_amount']) : null,
    ]);
    $isMajor = in_array(strtoupper((string) $item['severity']), ['MAJOR', 'CRITICAL'], true);
@endphp
<tr>
    <td class="text-center">{{ $item['no'] }}</td>
    <td class="text-center">
        <div>{{ $item['audit_date_label'] }}</div>
        @if($summary['audits_count'] > 1)
            <div class="muted" style="margin-top: 2px;">{{ $item['audit_number'] }}</div>
        @endif
    </td>
    <td>
        <div>{!! nl2br(e($item['finding_text'])) !!}</div>
        @if(!empty($metaNotes))
            <div class="muted" style="margin-top: 3px;">{{ implode('  •  ', $metaNotes) }}</div>
        @endif
    </td>
    <td>
        <div>
            <span class="bold" style="color: #4b5563;">Opini:</span><br>
            {!! nl2br(e($item['auditor_opinion'] ?: '—')) !!}
        </div>
        <div style="margin-top: 4px;">
            <span class="bold" style="color: #4b5563;">Rekomendasi:</span><br>
            {!! nl2br(e($item['recommendation'] ?: '—')) !!}
        </div>
    </td>
    <td class="text-center">
        <span class="{{ $isMajor ? 'bold' : '' }}">{{ $item['severity_label'] }}</span>
    </td>
    <td>
        @if(!empty($item['action_plan']))
            <div>{!! nl2br(e($item['action_plan'])) !!}</div>
        @else
            <div class="muted" style="font-style: italic;">Belum diisi</div>
        @endif
        @if(!empty($item['pic']) || !empty($item['deadline_label']))
            <div class="muted" style="margin-top: 3px;">
                @if(!empty($item['pic']))PIC: {{ $item['pic'] }}@endif
                @if(!empty($item['pic']) && !empty($item['deadline_label'])) &bull; @endif
                @if(!empty($item['deadline_label']))
                    Target: {{ $item['deadline_label'] }}{{ !empty($item['is_overdue']) ? ' (Terlambat)' : '' }}
                @endif
            </div>
        @endif
    </td>
    <td class="text-center">{{ $item['status_label'] }}</td>
</tr>
