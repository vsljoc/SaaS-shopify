{{-- What each role can do (TenantPolicy). $abilities: [label, owner, admin, staff] rows; null rows are skipped. --}}
<section class="panel{{ $class ?? '' }}" aria-labelledby="roles-title">
    <div class="panel__head"><h2 id="roles-title">What each role can do</h2></div>
    <div class="panel__body">
        <table class="table table--roles">
            <thead><tr><th scope="col"><span class="sr-only">Task</span></th><th scope="col">Owner</th><th scope="col">Admin</th><th scope="col">Staff</th></tr></thead>
            <tbody>
                @foreach (array_filter($abilities) as [$task, $owner, $admin, $staff])
                    <tr>
                        <th scope="row">{{ $task }}</th>
                        @foreach ([$owner, $admin, $staff] as $allowed)
                            <td>@if ($allowed)<x-icon name="check" class="icon yes" /><span class="sr-only">Yes</span>@else<span class="dash" aria-hidden="true">–</span><span class="sr-only">No</span>@endif</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
