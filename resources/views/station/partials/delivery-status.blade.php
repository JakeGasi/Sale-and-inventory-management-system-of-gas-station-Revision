<span @class([
    'badge',
    'station-status-good' => $status === 'approved',
    'station-status-warning' => $status === 'rejected',
    'text-bg-warning' => $status === 'pending',
])>{{ ucfirst($status) }}</span>
