<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Org scope — mmg-sales</title>
<style>
  :root {
    --ink: #17160f;
    --muted: #6f6c60;
    --rule: #e0dbcd;
    --bg: #fbf9f4;
    --panel: #fff;
    --done: #2f6f4f;
    --open: #a8621b;
    --bad: #a3312b;
  }
  * { box-sizing: border-box; }
  body {
    margin: 0;
    padding: 48px 32px 96px;
    background: var(--bg);
    color: var(--ink);
    font: 15px/1.55 ui-sans-serif, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", sans-serif;
  }
  main { max-width: 1040px; margin: 0 auto; }
  header { border-bottom: 2px solid var(--ink); padding-bottom: 20px; margin-bottom: 40px; }
  h1 { font-size: 30px; line-height: 1.1; margin: 0 0 8px; letter-spacing: -0.01em; }
  .sub { color: var(--muted); font-size: 13px; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
  h2 {
    font-size: 12px; text-transform: uppercase; letter-spacing: 0.12em;
    color: var(--muted); margin: 56px 0 16px; padding-bottom: 8px;
    border-bottom: 1px solid var(--rule);
  }
  .stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-top: 24px; }
  .stat { background: var(--panel); border: 1px solid var(--rule); padding: 14px 16px; }
  .stat b { display: block; font-size: 26px; font-weight: 600; letter-spacing: -0.02em; }
  .stat span { color: var(--muted); font-size: 12px; text-transform: uppercase; letter-spacing: 0.08em; }
  .stat.bad b { color: var(--bad); }
  .stat.good b { color: var(--done); }

  ol.phases { list-style: none; margin: 0; padding: 0; }
  ol.phases li {
    display: grid; grid-template-columns: 44px 1fr auto; gap: 16px; align-items: start;
    padding: 14px 0; border-bottom: 1px solid var(--rule);
  }
  .key {
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 13px; color: var(--muted); padding-top: 2px;
  }
  .phase-title { font-weight: 600; }
  .phase-detail { color: var(--muted); font-size: 13px; margin-top: 2px; }
  .pill {
    font-size: 11px; text-transform: uppercase; letter-spacing: 0.08em;
    border: 1px solid currentColor; padding: 2px 8px; white-space: nowrap;
  }
  .pill.done { color: var(--done); }
  .pill.open { color: var(--open); }
  .pill.bad { color: var(--bad); }

  .unit { border-left: 1px solid var(--rule); padding: 4px 0 4px 20px; margin-left: 8px; }
  .tree > .unit { margin-left: 0; border-left: 0; padding-left: 0; }
  .unit-head { display: flex; align-items: baseline; gap: 10px; flex-wrap: wrap; padding: 8px 0 2px; }
  .unit-name { font-weight: 600; font-size: 16px; }
  .meta { color: var(--muted); font-size: 12px; }
  .chip {
    font-size: 11px; padding: 1px 7px; border: 1px solid var(--rule);
    background: #f3efe4; color: #55523f; letter-spacing: 0.02em;
  }
  .chip.all { background: #ece5f5; border-color: #d8cdea; color: #4d3a6b; }
  .chip.terr { background: #e6efe9; border-color: #cfe0d6; color: #2f6f4f; }
  ul.members { list-style: none; margin: 4px 0 6px; padding: 0; }
  ul.members li { font-size: 13px; color: #3c3a30; padding: 1px 0; }
  ul.members li span { color: var(--muted); }
  .empty { color: var(--muted); font-size: 13px; font-style: italic; }

  table { width: 100%; border-collapse: collapse; font-size: 13px; }
  th {
    text-align: left; font-size: 11px; text-transform: uppercase; letter-spacing: 0.08em;
    color: var(--muted); font-weight: 500; padding: 8px 10px; border-bottom: 1px solid var(--rule);
  }
  td { padding: 7px 10px; border-bottom: 1px solid var(--rule); vertical-align: top; }
  td.num { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; text-align: right; width: 70px; }
  tr.diff { background: #fdf3ef; }
  code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; }
  footer { margin-top: 64px; color: var(--muted); font-size: 12px; border-top: 1px solid var(--rule); padding-top: 12px; }
</style>
</head>
<body>
<main>
  <header>
    <h1>Org scope</h1>
    <div class="sub">mmg-sales · {{ $database }} · generated {{ $generatedAt }}</div>

    <div class="stats">
      <div class="stat"><b>{{ $units->count() }}</b><span>Units</span></div>
      <div class="stat"><b>{{ $scopes->count() }}</b><span>Active users</span></div>
      <div class="stat {{ $drift === 0 ? 'good' : 'bad' }}">
        <b>{{ $drift }}</b><span>Scope drift</span>
      </div>
    </div>
  </header>

  <h2>Phases</h2>
  <ol class="phases">
    @foreach ($phases as $phase)
      <li>
        <div class="key">{{ $phase['key'] }}</div>
        <div>
          <div class="phase-title">{{ $phase['title'] }}</div>
          <div class="phase-detail">{{ $phase['detail'] }}</div>
        </div>
        <span class="pill {{ $phase['status'] }}">{{ $phase['status'] }}</span>
      </li>
    @endforeach
  </ol>

  <h2>The tree</h2>
  @if ($units->isEmpty())
    <p class="empty">No units yet — run <code>php artisan org:backfill-units --force</code>.</p>
  @else
    <div class="tree">
      @foreach ($units->whereNull('parent_id') as $root)
        @include('org-visualizer-node', ['unit' => $root, 'byParent' => $byParent])
      @endforeach
    </div>
  @endif

  <h2>Scope per user</h2>
  <table>
    <thead>
      <tr>
        <th>User</th>
        <th>Unit</th>
        <th class="num">Before</th>
        <th class="num">After</th>
        <th>Diff</th>
      </tr>
    </thead>
    <tbody>
      @foreach ($scopes as $row)
        <tr class="{{ $row['same'] ? '' : 'diff' }}">
          <td>#{{ $row['user']->id }} {{ $row['user']->name }}</td>
          <td class="meta">{{ $row['user']->orgUnit?->name ?? '—' }}</td>
          <td class="num">{{ $row['before'] === null ? 'all' : count($row['before']) }}</td>
          <td class="num">{{ $row['after'] === null ? 'all' : count($row['after']) }}</td>
          <td>
            @if ($row['same'])
              <span class="pill done">same</span>
            @else
              <span class="pill bad">changes</span>
            @endif
          </td>
        </tr>
      @endforeach
    </tbody>
  </table>

  <footer>
    <code>org:visualize</code> · before = <code>SalesScopeService::ownBookUserIds()</code> ·
    after = <code>OrgScopeService::scopeUserIds()</code>
  </footer>
</main>
</body>
</html>
