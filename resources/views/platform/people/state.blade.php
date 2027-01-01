@php([$tone, $word] = ['active' => ['badge--ok', 'In use'], 'suspended' => ['badge--bad', 'Offline'], 'closed' => ['badge--warn', 'Deleted'], 'provisioning' => ['badge--info', 'Setting up'], 'provisioning_failed' => ['badge--bad', 'Setup failed']][$site->status] ?? ['', $site->status])
<span class="badge {{ $tone }}">{{ $word }}</span>
