@php($children = $byParent->get($unit->id, collect()))
<div class="unit">
  <div class="unit-head">
    <span class="unit-name">{{ $unit->name }}</span>
    @if ($unit->see_all)
      <span class="chip all">see all</span>
    @endif
    @foreach ($unit->territories as $territory)
      <span class="chip terr">{{ $territory->name }}</span>
    @endforeach
    @if ($unit->position)
      <span class="chip">{{ $unit->position->name }}</span>
    @endif
    @if (! $unit->is_active)
      <span class="chip">inactive</span>
    @endif
  </div>

  <div class="meta">
    @if ($unit->leader)
      leads: {{ $unit->leader->name }}
    @else
      no leader set
    @endif
    · {{ $unit->users->count() }} {{ \Illuminate\Support\Str::plural('member', $unit->users->count()) }}
  </div>

  @if ($unit->users->isNotEmpty())
    <ul class="members">
      @foreach ($unit->users->sortBy('name') as $member)
        <li>
          {{ $member->name }}
          @if ($member->position)
            <span>— {{ $member->position->name }}</span>
          @endif
          @if ($member->id === $unit->leader_user_id)
            <span>· leader</span>
          @endif
        </li>
      @endforeach
    </ul>
  @endif

  @foreach ($children as $child)
    @include('org-visualizer-node', ['unit' => $child, 'byParent' => $byParent])
  @endforeach
</div>
