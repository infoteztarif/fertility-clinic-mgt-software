@props(['value'])
@php
    $tone = match ($value) {
        'Outcome_Positive', 'Positive', 'Administered', 'Converted', 'Verified', 'Signed', 'Active', 'Stored', 'Delivered' => 'success',
        'Outcome_Failed', 'Negative', 'Clinical Miscarriage', 'Overdue', 'Suspended', 'Complication' => 'danger',
        'Pending', 'Quarantined', 'Biochemical Pregnancy', 'OPU_Scheduled', 'Consult Scheduled' => 'warn',
        'Cancelled', 'Dropped', 'Disposed', 'Thawed', 'Transferred' => 'muted',
        default => 'info',
    };
@endphp
<span {{ $attributes->class(['tag', "tag-{$tone}"]) }}>{{ $slot->isEmpty() ? str_replace('_', ' ', $value) : $slot }}</span>
