<?php
require_once __DIR__ . '/rankings.php';

// Team game score chart: one line per player when a single fantasy team is selected,
// or the top 10 free agents (by the current ranking) when Free Agents is selected
$team_chart = null;
$is_free_agents = $ffsnba_team === '__free_agents__';
$chart_ids = [];
if ($has_game_score && $has_fantasy && $show_ffsnba && $ffsnba_team !== '' && ($is_free_agents || !str_starts_with($ffsnba_team, '__')) && !empty($players)) {
    $chart_players = $is_free_agents ? array_slice($players, 0, 10) : $players;
    if ($date_mode === 'selected_dates') {
        [$chart_from, $chart_to] = [$date_from, $date_to];
    } else {
        $range = $db->query('SELECT MIN(game_date) AS lo, MAX(game_date) AS hi FROM game_logs')->fetch();
        [$chart_from, $chart_to] = [$range['lo'], $range['hi']];
    }
    $ids = array_column($chart_players, 'player_id');
    $chart_ids = array_flip($ids);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT player_id, game_id, game_date, matchup, wl, game_score FROM game_logs
            WHERE player_id IN ($in) AND game_date >= ? AND game_date <= ?
            ORDER BY game_date";
    $stmt = $db->prepare($sql);
    $stmt->execute([...$ids, $chart_from, $chart_to]);
    $by_player = [];
    foreach ($stmt->fetchAll() as $g) {
        $by_player[$g['player_id']][] = ['date' => $g['game_date'], 'matchup' => $g['matchup'], 'wl' => $g['wl'], 'gs' => round((float)$g['game_score'], 1)];
    }
    if ($is_free_agents) {
        // Free agents have no roster, so color slots follow rank order
        $slots = $chart_ids;
    } else {
        // Color slots come from the whole roster sorted by name, so filters and dates never repaint a player
        $stmt = $db->prepare("SELECT f.player_id FROM fantasy_rosters f LEFT JOIN players p ON p.player_id = f.player_id
                              WHERE f.fantasy_team = ? ORDER BY COALESCE(p.player_name, ''), f.player_id");
        $stmt->execute([$ffsnba_team]);
        $slots = array_flip($stmt->fetchAll(PDO::FETCH_COLUMN));
    }
    $team_chart = [
        'label' => $is_free_agents ? 'Top ' . count($chart_players) . ' free agents' : $ffsnba_team, 'from' => $chart_from, 'to' => $chart_to, 'repl' => 10,
        'players' => array_map(fn($p) => ['id' => (string)$p['player_id'], 'name' => $p['player_name'], 'slot' => $slots[$p['player_id']] ?? 0, 'games' => $by_player[$p['player_id']] ?? []], $chart_players),
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>NBA Stats History &mdash; Z-Score Rankings</title>
    <script>
        // Apply theme before render to prevent flash
        (function() {
            var saved = localStorage.getItem('theme');
            if (saved) document.documentElement.setAttribute('data-theme', saved);
        })();
    </script>
    <style>
        :root {
            --bg: #f5f5f5;
            --text: #333;
            --text-muted: #666;
            --text-faint: #888;
            --surface: #fff;
            --surface-alt: #f9f9f9;
            --hover: #e8edf5;
            --border: #e0e0e0;
            --shadow: rgba(0,0,0,0.1);
            --input-border: #ccc;
            --accent: #1d428a;
            --accent-hover: #163570;
            --accent-text: #fff;
            --z-pos: #2e7d32;
            --z-neg: #c62828;
            --punt-bg: #f0f2f5;
            --th-separator: rgba(255,255,255,0.3);
            /* Player colors for the team chart (validated categorical palette, light surface) */
            --s1: #2a78d6; --s2: #eb6834; --s3: #1baf7a; --s4: #eda100;
            --s5: #e87ba4; --s6: #008300; --s7: #6250d6; --s8: #e34948;
        }
        @media (prefers-color-scheme: dark) {
            :root:not([data-theme="light"]) {
                --bg: #1a1a2e;
                --text: #e0e0e0;
                --text-muted: #aaa;
                --text-faint: #888;
                --surface: #16213e;
                --surface-alt: #1a2744;
                --hover: #1f2f50;
                --border: #2a3a5c;
                --shadow: rgba(0,0,0,0.3);
                --input-border: #3a4a6c;
                --accent: #5b8bd4;
                --accent-hover: #7aa3e0;
                --accent-text: #fff;
                --z-pos: #66bb6a;
                --z-neg: #ef5350;
                --punt-bg: #1a2744;
                --th-separator: rgba(255,255,255,0.15);
            --s1: #3987e5; --s2: #d95926; --s3: #199e70; --s4: #c98500;
            --s5: #d55181; --s6: #008300; --s7: #9085e9; --s8: #e66767;
            }
        }
        :root[data-theme="dark"] {
            --bg: #1a1a2e;
            --text: #e0e0e0;
            --text-muted: #aaa;
            --text-faint: #888;
            --surface: #16213e;
            --surface-alt: #1a2744;
            --hover: #1f2f50;
            --border: #2a3a5c;
            --shadow: rgba(0,0,0,0.3);
            --input-border: #3a4a6c;
            --accent: #5b8bd4;
            --accent-hover: #7aa3e0;
            --accent-text: #fff;
            --z-pos: #66bb6a;
            --z-neg: #ef5350;
            --punt-bg: #1a2744;
            --th-separator: rgba(255,255,255,0.15);
            --s1: #3987e5; --s2: #d95926; --s3: #199e70; --s4: #c98500;
            --s5: #d55181; --s6: #008300; --s7: #9085e9; --s8: #e66767;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; background: var(--bg); color: var(--text); padding: 1.5rem; }
        h1 { margin-bottom: 0.25rem; }
        .home-link { color: inherit; text-decoration: none; }
        .home-link:hover { text-decoration: underline; }
        #theme-toggle { background: none; border: 1px solid var(--border); border-radius: 4px; cursor: pointer; font-size: 1.2rem; padding: 0.2rem 0.5rem; line-height: 1; color: var(--text); }
        #theme-toggle:hover { background: var(--hover); }
        .subtitle { color: var(--text-muted); margin-bottom: 1.5rem; }
        .controls { background: var(--surface); border-radius: 8px; padding: 1rem 1.5rem; margin-bottom: 1.5rem; box-shadow: 0 1px 3px var(--shadow); display: flex; gap: 1.5rem; align-items: center; flex-wrap: wrap; }
        .controls label { font-weight: 600; font-size: 0.9rem; }
        .controls input[type="date"], .controls input[type="number"] { padding: 0.4rem; font-size: 0.9rem; border: 1px solid var(--input-border); border-radius: 4px; background: var(--surface); color: var(--text); }
        .controls input[type="number"] { width: 60px; }
        .controls button { padding: 0.5rem 1.25rem; font-size: 0.9rem; background: var(--accent); color: var(--accent-text); border: none; border-radius: 4px; cursor: pointer; }
        .controls button:hover { background: var(--accent-hover); }
        .date-mode-group { display: flex; flex-direction: column; gap: 0.3rem; }
        .date-mode-group > label { font-weight: 600; font-size: 0.9rem; display: flex; align-items: center; gap: 0.4rem; cursor: pointer; }
        .date-inputs { display: none; align-items: center; gap: 0.5rem; margin-top: 0.25rem; flex-wrap: wrap; }
        .date-inputs.open { display: flex; }
        .min-games-group { display: flex; align-items: center; gap: 0.5rem; }
        .punt-toggle { display: flex; align-items: center; gap: 0.5rem; }
        .calc-mode-group { display: flex; align-items: center; gap: 0.5rem; }
        .calc-mode-group select { padding: 0.4rem; font-size: 0.9rem; border: 1px solid var(--input-border); border-radius: 4px; background: var(--surface); color: var(--text); }
        .punt-panel { display: none; gap: 0.75rem; flex-wrap: wrap; padding: 0.75rem 0 0; width: 100%; }
        .punt-panel.open { display: flex; }
        .punt-panel label { font-weight: 400; font-size: 0.85rem; display: flex; align-items: center; gap: 0.3rem; cursor: pointer; }
        .fantasy-team { font-size: 0.75rem; color: var(--text-muted); }
        .pos-filters { display: flex; gap: 0.6rem; }
        .pos-filters label { font-size: 0.85rem; display: flex; align-items: center; gap: 0.2rem; cursor: pointer; }
        .pos-col { font-size: 0.75rem; color: var(--text-muted); }
        .dleague-badge { font-size: 0.65rem; font-weight: 700; color: var(--text-faint); border: 1px solid var(--border); border-radius: 3px; padding: 0 0.25rem; margin-left: 0.35rem; vertical-align: middle; }
        .player-count { color: var(--text-muted); font-size: 0.9rem; margin-bottom: 1rem; }
        table { width: 100%; border-collapse: collapse; background: var(--surface); border-radius: 8px; box-shadow: 0 1px 3px var(--shadow); font-size: 0.85rem; }
        th, td { padding: 0.4rem 0.6rem; text-align: center; white-space: nowrap; }
        th { background: var(--accent); color: var(--accent-text); font-size: 0.75rem; text-transform: uppercase; position: sticky; top: 0; z-index: 10; }
        th.section-start { border-left: 2px solid var(--th-separator); }
        td.section-start { border-left: 2px solid var(--border); }
        tr:nth-child(even) { background: var(--surface-alt); }
        tr:hover { background: var(--hover); }
        td.player-name { text-align: left; font-weight: 500; }
        td.player-name a { color: var(--accent); text-decoration: none; }
        td.player-name a:hover { text-decoration: underline; }
        .z-pos { color: var(--z-pos); }
        .z-neg { color: var(--z-neg); }
        .z-total { font-weight: 700; font-size: 0.95rem; }
        .rank-col { color: var(--text-faint); font-weight: 600; }
        th.sortable { cursor: pointer; user-select: none; }
        th.sortable:hover { background: var(--accent-hover); }
        th.sortable::after { content: ' \2195'; opacity: 0.4; font-size: 0.7rem; }
        th.sort-asc::after { content: ' \2191'; opacity: 1; }
        th.sort-desc::after { content: ' \2193'; opacity: 1; }
        .salary-col { font-weight: 600; color: var(--accent); }
        #log-btn { background: none; border: 1px solid var(--border); border-radius: 4px; cursor: pointer; font-size: 0.8rem; padding: 0.2rem 0.5rem; line-height: 1; color: var(--text); position: relative; }
        #log-btn:hover { background: var(--hover); }
        .log-popup { display: none; position: absolute; top: 100%; right: 0; margin-top: 0.5rem; background: var(--surface); border: 1px solid var(--border); border-radius: 8px; box-shadow: 0 4px 12px var(--shadow); padding: 0.75rem; z-index: 100; min-width: 340px; }
        .log-popup.open { display: block; }
        .log-popup h3 { font-size: 0.8rem; text-transform: uppercase; color: var(--text-muted); margin-bottom: 0.5rem; }
        .log-popup table { font-size: 0.8rem; width: 100%; box-shadow: none; border-radius: 0; }
        .log-popup th, .log-popup td { padding: 0.25rem 0.5rem; }
        .log-popup .empty { color: var(--text-faint); font-size: 0.8rem; font-style: italic; }
        .site-footer { margin: 24px 0 8px; text-align: center; font-size: 13px; color: var(--text-faint); }
        .site-footer a { color: var(--text-muted); }
        .chart-card { position: relative; background: var(--surface); border-radius: 8px; padding: 0.75rem 1rem 0.5rem; margin-bottom: 1.5rem; box-shadow: 0 1px 3px var(--shadow); }
        .chart-head { display: flex; align-items: center; gap: 0.75rem; margin-bottom: 0.25rem; }
        .chart-title { font-size: 0.9rem; font-weight: 600; color: var(--text); }
        .chart-pin { font-size: 0.8rem; color: var(--text-muted); }
        .chart-pin button { background: none; border: none; color: var(--accent); cursor: pointer; font-size: 0.8rem; padding: 0; }
        .chart-actions { margin-left: auto; display: flex; gap: 0.5rem; align-items: center; }
        .chart-seg { display: inline-flex; border: 1px solid var(--border); border-radius: 4px; overflow: hidden; }
        .chart-seg button { background: none; border: none; color: var(--text-muted); cursor: pointer; font-size: 0.8rem; padding: 0.2rem 0.6rem; }
        .chart-seg button + button { border-left: 1px solid var(--border); }
        .chart-seg button:hover { background: var(--hover); color: var(--text); }
        .chart-seg button.on { background: var(--accent); color: var(--accent-text); }
        .chart-toggle { background: none; border: 1px solid var(--border); border-radius: 4px; color: var(--text-muted); cursor: pointer; font-size: 1rem; line-height: 1; padding: 0.15rem 0.45rem; }
        .chart-toggle:hover { background: var(--hover); color: var(--text); }
        .chart-show { background: none; border: 1px solid var(--border); border-radius: 4px; color: var(--text-muted); cursor: pointer; font-size: 0.85rem; padding: 0.3rem 0.7rem; margin-bottom: 1rem; }
        .chart-show:hover { background: var(--hover); color: var(--text); }
        #gs-chart svg { display: block; width: 100%; }
        .gs-grid { stroke: var(--border); stroke-width: 1; }
        .gs-axis-text { fill: var(--text-muted); font-size: 11px; }
        .gs-ref { stroke: var(--text-faint); stroke-width: 1; stroke-dasharray: 4 3; }
        .gs-ref-text { fill: var(--text-muted); font-size: 11px; }
        .gs-bg { fill: none; stroke: var(--text-faint); stroke-width: 1.25; stroke-opacity: 0.5; stroke-linejoin: round; stroke-linecap: round; pointer-events: none; }
        .gs-bg-dot { fill: var(--text-faint); fill-opacity: 0.6; pointer-events: none; }
        #gs-chart.has-active .gs-bg { stroke-opacity: 0.25; }
        .gs-line { fill: none; stroke: var(--accent); stroke-width: 2.5; stroke-linejoin: round; stroke-linecap: round; pointer-events: none; }
        .gs-dot { fill: var(--accent); stroke: var(--surface); stroke-width: 2; pointer-events: none; }
        .gs-dot.active { r: 6; }
        .gs-crosshair { stroke: var(--text-faint); stroke-width: 1; pointer-events: none; }
        .chart-tip { position: absolute; pointer-events: none; background: var(--surface); border: 1px solid var(--border); border-radius: 6px; box-shadow: 0 2px 6px var(--shadow); padding: 0.35rem 0.55rem; font-size: 0.8rem; white-space: nowrap; color: var(--text-muted); z-index: 20; }
        .chart-tip strong { color: var(--text); }
        #rankings tbody tr.gs-hl { background: var(--hover); }
        #rankings tbody tr.gs-pinned { background: var(--hover); box-shadow: inset 3px 0 0 var(--accent); }
        #rankings tbody tr[data-player-id] { cursor: pointer; }
        .gs-ser { fill: none; stroke-width: 1.75; stroke-linejoin: round; stroke-linecap: round; pointer-events: none; }
        .gs-ser-dot { pointer-events: none; }
        #gs-chart.has-active .gs-ser, #gs-chart.has-active .gs-ser-dot { opacity: 0.18; }
        .gs-key { display: flex; flex-wrap: wrap; gap: 0.2rem 0.4rem; padding: 0.4rem 0 0.25rem; }
        .gs-key[hidden] { display: none; }
        .gs-key button { display: inline-flex; align-items: center; gap: 0.35rem; background: none; border: 1px solid transparent; border-radius: 4px; color: var(--text-muted); cursor: pointer; font-size: 0.8rem; padding: 0.15rem 0.4rem; }
        .gs-key button:hover, .gs-key button.on { background: var(--hover); color: var(--text); }
        .gs-key button.pinned { border-color: var(--border); color: var(--text); font-weight: 600; }
        .gs-sample { display: inline-block; flex: none; vertical-align: middle; }
        .gs-swatch { display: none; margin-right: 0.4rem; }
        #rankings.gs-colored .gs-swatch { display: inline-block; }
    </style>
</head>
<body>
    <h1><a href="https://zscore.mascasa.cc" class="home-link">NBA Z-Score Rankings</a></h1>
    <p class="subtitle">2026-27 Season &mdash; <?= count($categories) ?>-Category<?= !empty($punt) ? ' (punting ' . count($punt) . ')' : '' ?></p>

    <form class="controls" method="get" action="/">
        <input type="hidden" name="apply" value="1">
        <input type="hidden" id="date_mode_input" name="date_mode" value="<?= htmlspecialchars($date_mode) ?>">
        <div class="date-mode-group">
            <label><input type="checkbox" id="mode_full" <?= $date_mode !== 'selected_dates' ? 'checked' : '' ?>> Full Season</label>
            <label><input type="checkbox" id="mode_dates" <?= $date_mode === 'selected_dates' ? 'checked' : '' ?>> Selected Dates</label>
            <div class="date-inputs<?= $date_mode === 'selected_dates' ? ' open' : '' ?>" id="date_inputs">
                <input type="date" name="from" value="<?= htmlspecialchars($date_from) ?>">
                <span>to</span>
                <input type="date" name="to" value="<?= htmlspecialchars($date_to) ?>">
            </div>
        </div>
        <div class="min-games-group">
            <input type="checkbox" id="use_min_games" name="use_min_games" value="1" <?= $use_min_games ? 'checked' : '' ?>>
            <label for="use_min_games">Min games</label>
            <input type="number" name="min_games" value="<?= $min_games ?>" min="1" max="82">
        </div>
        <div class="punt-toggle">
            <input type="checkbox" id="punt_toggle" <?= !empty($punt) ? 'checked' : '' ?>>
            <label for="punt_toggle">Punt</label>
        </div>
        <?php if ($has_fantasy): ?>
        <div class="punt-toggle">
            <input type="checkbox" id="show_ffsnba" name="show_ffsnba" value="1" <?= $show_ffsnba ? 'checked' : '' ?>>
            <label for="show_ffsnba">FFSNBA</label>
            <select name="ffsnba_team" id="ffsnba_team" style="<?= $show_ffsnba ? '' : 'display:none;' ?> padding:0.4rem; font-size:0.9rem; border:1px solid var(--input-border); border-radius:4px; background:var(--surface); color:var(--text);">
                <option value="">All Players</option>
                <option value="__free_agents__" <?= $ffsnba_team === '__free_agents__' ? 'selected' : '' ?>>Free Agents</option>
                <option value="__dleague__" <?= $ffsnba_team === '__dleague__' ? 'selected' : '' ?>>D-League</option>
                <?php foreach ($fantasy_teams as $team): ?>
                <option value="<?= htmlspecialchars($team) ?>" <?= $ffsnba_team === $team ? 'selected' : '' ?>><?= htmlspecialchars($team) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($has_positions): ?>
            <div class="pos-filters" id="pos_filters" style="<?= $show_ffsnba ? '' : 'display:none;' ?>">
                <?php foreach (array_keys($position_matches) as $pos): $pos_id = 'pos_' . str_replace('/', '', $pos); ?>
                <label for="<?= $pos_id ?>"><input type="checkbox" id="<?= $pos_id ?>" name="pos[]" value="<?= $pos ?>" <?= in_array($pos, $ffsnba_pos) ? 'checked' : '' ?>><?= $pos ?></label>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="calc-mode-group">
            <label for="calc_mode">Method</label>
            <select name="calc_mode" id="calc_mode">
                <option value="strict" <?= $calc_mode === 'strict' ? 'selected' : '' ?>>Strict Z-Score</option>
                <option value="minmax" <?= $calc_mode === 'minmax' ? 'selected' : '' ?>>Min-Max Normalization</option>
                <option value="minmax_median" <?= $calc_mode === 'minmax_median' ? 'selected' : '' ?>>Min-Max Median</option>
                <option value="combined" <?= $calc_mode === 'combined' ? 'selected' : '' ?>>Claude Combined</option>
            </select>
        </div>
        <button type="submit">Update</button>
        <div style="margin-left: auto; display: flex; gap: 0.5rem; align-items: center;">
            <div style="position: relative; display: inline-block;">
                <button type="button" id="log-btn" title="Loader run history">Log</button>
                <div class="log-popup" id="log-popup">
                    <h3>Loader History</h3>
                    <?php
                    try {
                        $loader_runs = $db->query("SELECT run_date, duration_seconds, total_players, total_games FROM loader_runs ORDER BY run_date DESC LIMIT 5")->fetchAll();
                    } catch (PDOException $e) {
                        $loader_runs = [];
                    }
                    if (!empty($loader_runs)): ?>
                    <table>
                        <thead><tr><th>Date</th><th>Duration</th><th>Players</th><th>Games</th></tr></thead>
                        <tbody>
                        <?php foreach ($loader_runs as $run):
                            $mins = intdiv($run['duration_seconds'], 60);
                            $secs = $run['duration_seconds'] % 60;
                            $date = date('M j g:ia', strtotime($run['run_date']));
                        ?>
                            <tr>
                                <td><?= $date ?></td>
                                <td><?= $mins ?>m <?= $secs ?>s</td>
                                <td><?= number_format($run['total_players']) ?></td>
                                <td><?= number_format($run['total_games']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                        <p class="empty">No run history yet</p>
                    <?php endif; ?>
                </div>
            </div>
            <button type="button" id="theme-toggle" title="Toggle dark mode"></button>
        </div>
        <div class="punt-panel <?= !empty($punt) ? 'open' : '' ?>">
            <?php
            $punt_labels = [
                'fg_impact' => 'FG%', 'ft_impact' => 'FT%', 'fg3m' => '3PM', 'pts' => 'PTS',
                'reb' => 'REB', 'ast' => 'AST', 'stl' => 'STL', 'blk' => 'BLK',
            ];
            foreach ($punt_labels as $val => $label): ?>
                <label>
                    <input type="checkbox" name="punt[]" value="<?= $val ?>" <?= in_array($val, $punt) ? 'checked' : '' ?>>
                    <?= $label ?>
                </label>
            <?php endforeach; ?>
        </div>
    </form>

    <p class="player-count"><?= count($players) ?> players</p>

    <?php if ($team_chart): ?>
    <div class="chart-card" id="gs-chart-card">
        <div class="chart-head">
            <h2 class="chart-title" id="gs-chart-title">Game score by game</h2>
            <span class="chart-pin" id="gs-pin" hidden></span>
            <div class="chart-actions">
                <div class="chart-seg" role="group" aria-label="Line colors" id="gs-color-seg">
                    <button type="button" data-colors="gray">Gray</button>
                    <button type="button" data-colors="color">Colors</button>
                </div>
                <div class="chart-seg" role="group" aria-label="Chart values" id="gs-mode-seg">
                    <button type="button" data-mode="game">Per game</button>
                    <button type="button" data-mode="avg5">5-game avg</button>
                </div>
                <button type="button" class="chart-toggle" id="gs-chart-hide" title="Hide chart" aria-label="Hide chart">&times;</button>
            </div>
        </div>
        <div id="gs-chart"></div>
        <div class="gs-key" id="gs-key" hidden></div>
        <div class="chart-tip" id="gs-tip" hidden></div>
    </div>
    <button type="button" class="chart-show" id="gs-chart-show" hidden>Show game score chart</button>
    <?php endif; ?>

    <?php if (!empty($players)): ?>
    <div style="overflow: auto; max-height: 80vh;">
    <table id="rankings">
        <?php
        // Column definitions for avg and z-score sections
        $avg_cols = [
            'fg_impact' => 'FG%', 'ft_impact' => 'FT%', 'fg3m' => '3PM', 'pts' => 'PTS',
            'reb' => 'REB', 'ast' => 'AST', 'stl' => 'STL', 'blk' => 'BLK',
        ];
        $z_cols = [
            'fg_impact' => 'zFG', 'ft_impact' => 'zFT', 'fg3m' => 'z3PM', 'pts' => 'zPTS',
            'reb' => 'zREB', 'ast' => 'zAST', 'stl' => 'zSTL', 'blk' => 'zBLK',
        ];
        $col = 0;
        ?>
        <thead>
            <tr>
                <th class="sortable" data-col="<?= $col++ ?>" data-type="num">#</th>
                <th class="sortable" data-col="<?= $col++ ?>" data-type="str">Player</th>
                <?php if ($has_fantasy && $show_ffsnba): ?>
                <th class="sortable" data-col="<?= $col++ ?>" data-type="str">Team</th>
                <th class="sortable" data-col="<?= $col++ ?>" data-type="num">Salary</th>
                <?php if ($has_positions): ?>
                <th class="sortable" data-col="<?= $col++ ?>" data-type="str">Pos</th>
                <?php endif; ?>
                <?php endif; ?>
                <th class="sortable" data-col="<?= $col++ ?>" data-type="num">GP</th>
                <th class="sortable" data-col="<?= $col++ ?>" data-type="num">MIN</th>
                <th class="sortable section-start" data-col="<?= $col++ ?>" data-type="num">Z-Total</th>
                <?php if ($has_game_score): ?>
                <th class="sortable" data-col="<?= $col++ ?>" data-type="num" title="Average game score">GmSc</th>
                <?php endif; ?>
                <?php $first_avg = true; foreach ($avg_cols as $key => $label):
                    if (in_array($key, $punt)) continue; ?>
                    <th class="sortable<?= $first_avg ? ' section-start' : '' ?>" data-col="<?= $col++ ?>" data-type="num"><?= $label ?></th>
                <?php $first_avg = false; endforeach; ?>
                <?php $first_z = true; foreach ($z_cols as $key => $label):
                    if (in_array($key, $punt)) continue; ?>
                    <th class="sortable<?= $first_z ? ' section-start' : '' ?>" data-col="<?= $col++ ?>" data-type="num"><?= $label ?></th>
                <?php $first_z = false; endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php
            // Map category keys to their display value getters
            $avg_display = [
                'fg_impact' => fn($p) => $p['fg_pct'] . '%',
                'ft_impact' => fn($p) => $p['ft_pct'] . '%',
                'fg3m' => fn($p) => $p['fg3m'],
                'pts' => fn($p) => $p['pts'],
                'reb' => fn($p) => $p['reb'],
                'ast' => fn($p) => $p['ast'],
                'stl' => fn($p) => $p['stl'],
                'blk' => fn($p) => $p['blk'],
            ];
            // Pass the current filters to the player page so its back link can restore them
            $back_param = ($_SERVER['QUERY_STRING'] ?? '') !== '' ? '&back=' . urlencode($_SERVER['QUERY_STRING']) : '';
            foreach ($players as $p): ?>
            <tr<?= isset($chart_ids[$p['player_id']]) ? ' data-player-id="' . htmlspecialchars((string)$p['player_id']) . '"' : '' ?>>
                <td class="rank-col"><?= $p['rank'] ?></td>
                <td class="player-name">
                    <a href="<?= htmlspecialchars('/player.php?id=' . $p['player_id'] . ($date_mode === 'selected_dates' ? '&from=' . urlencode($date_from) . '&to=' . urlencode($date_to) : '') . $back_param) ?>">
                        <?= htmlspecialchars($p['player_name']) ?>
                    </a><?php if ($has_fantasy && $p['is_dleague']): ?><span class="dleague-badge" title="D-League">D</span><?php endif; ?>
                </td>
                <?php if ($has_fantasy && $show_ffsnba): ?>
                <td class="fantasy-team"><?= $p['fantasy_team'] ? htmlspecialchars($p['fantasy_team']) : '—' ?></td>
                <td class="salary-col"><?= $p['fantasy_salary'] ? '$' . number_format($p['fantasy_salary'], 2) . 'M' : '—' ?></td>
                <?php if ($has_positions): ?>
                <td class="pos-col"><?= $p['position'] ? htmlspecialchars($p['position']) : '—' ?></td>
                <?php endif; ?>
                <?php endif; ?>
                <td><?= $p['gp'] ?></td>
                <td><?= $p['min'] ?></td>
                <td class="section-start z-total <?= $p['z_total'] >= 0 ? 'z-pos' : 'z-neg' ?>">
                    <?= $p['z_total'] >= 0 ? '+' : '' ?><?= number_format($p['z_total'], 2) ?>
                </td>
                <?php if ($has_game_score): ?>
                <td><?= number_format($p['game_score'], 1) ?></td>
                <?php endif; ?>
                <?php $first_avg = true; foreach ($avg_display as $key => $getter):
                    if (in_array($key, $punt)) continue; ?>
                    <td<?= $first_avg ? ' class="section-start"' : '' ?>><?= $getter($p) ?></td>
                <?php $first_avg = false; endforeach; ?>
                <?php $first_z = true; foreach ($categories as $cat):  ?>
                    <td class="<?= $first_z ? 'section-start ' : '' ?><?= $p['z_'.$cat] >= 0 ? 'z-pos' : 'z-neg' ?>">
                        <?= $p['z_'.$cat] >= 0 ? '+' : '' ?><?= number_format($p['z_'.$cat], 2) ?>
                    </td>
                <?php $first_z = false; endforeach; ?>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php else: ?>
        <p style="color: #888; font-style: italic;">No data for this date range.</p>
    <?php endif; ?>

<?php if ($team_chart): ?>
<script>
(function() {
    var DATA = <?= json_encode($team_chart, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var NS = 'http://www.w3.org/2000/svg';
    var DAY = 86400000;
    var MONTHS = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    var card = document.getElementById('gs-chart-card');
    var host = document.getElementById('gs-chart');
    var tip = document.getElementById('gs-tip');
    var pinLabel = document.getElementById('gs-pin');
    var title = document.getElementById('gs-chart-title');
    var showBtn = document.getElementById('gs-chart-show');
    var segBtns = card.querySelectorAll('#gs-mode-seg button');
    var colorBtns = card.querySelectorAll('#gs-color-seg button');
    var keyEl = document.getElementById('gs-key');
    var table = document.getElementById('rankings');
    var rows = {};
    document.querySelectorAll('#rankings tr[data-player-id]').forEach(function(tr) { rows[tr.dataset.playerId] = tr; });
    // 8 validated colors, then the same colors dashed, then dotted: each roster slot gets a unique pair
    var DASHES = ['', '6 4', '1.5 3.5'];
    function colorOf(p) { return 'var(--s' + (p.slot % 8 + 1) + ')'; }
    function dashOf(p) { return DASHES[Math.floor(p.slot / 8) % DASHES.length]; }
    function sample(p, w) {
        var s = el('svg', { width: w, height: 10, class: 'gs-sample', 'aria-hidden': 'true' });
        var ln = el('line', { x1: 1, x2: w - 1, y1: 5, y2: 5, 'stroke-width': 2.5, 'stroke-linecap': 'round' }, s);
        ln.style.stroke = colorOf(p);
        if (dashOf(p)) ln.setAttribute('stroke-dasharray', dashOf(p));
        return s;
    }

    function parseDate(s) { var p = s.split('-'); return Date.UTC(+p[0], +p[1] - 1, +p[2]); }
    function fmtDate(t) { var d = new Date(t); return MONTHS[d.getUTCMonth()] + ' ' + d.getUTCDate(); }
    function el(name, attrs, parent) {
        var e = document.createElementNS(NS, name);
        for (var k in attrs) e.setAttribute(k, attrs[k]);
        if (parent) parent.appendChild(e);
        return e;
    }
    function niceStep(range, target) {
        var raw = range / target, mag = Math.pow(10, Math.floor(Math.log10(raw)));
        var steps = [1, 2, 2.5, 5, 10];
        for (var i = 0; i < steps.length; i++) if (steps[i] * mag >= raw) return steps[i] * mag;
        return 10 * mag;
    }

    // Each game carries its own score and the rolling average of the player's last 5 games (fewer at the start)
    var players = DATA.players.map(function(p) {
        var games = p.games.map(function(g, i) {
            var win = p.games.slice(Math.max(0, i - 4), i + 1);
            var avg = win.reduce(function(s, w) { return s + w.gs; }, 0) / win.length;
            return Object.assign({ t: parseDate(g.date), avg5: Math.round(avg * 10) / 10 }, g);
        });
        return { id: p.id, name: p.name, slot: p.slot, games: games };
    });

    var colors = 'gray';
    try { if (localStorage.getItem('gsTeamColors') === 'color') colors = 'color'; } catch (e) {}

    // Table swatches (shown only in color mode) and the key, built once
    var keyBtns = [];
    players.forEach(function(p, pi) {
        var row = rows[p.id];
        if (row && p.games.length) {
            var sw = sample(p, 18); sw.classList.add('gs-swatch');
            var cell = row.querySelector('td.player-name'); cell.insertBefore(sw, cell.firstChild);
        }
        if (!p.games.length) return;
        var b = document.createElement('button'); b.type = 'button';
        b.appendChild(sample(p, 22));
        b.appendChild(document.createTextNode(p.name));
        b.addEventListener('mouseenter', function() { if (state.pinned < 0) setActive(pi, -1); });
        b.addEventListener('mouseleave', function() { clearHover(); });
        b.addEventListener('click', function() { pin(state.pinned === pi ? -1 : pi); });
        keyBtns[pi] = b;
        keyEl.appendChild(b);
    });
    function markKey() {
        keyBtns.forEach(function(b, pi) {
            if (!b) return;
            b.classList.toggle('on', pi === state.active);
            b.classList.toggle('pinned', pi === state.pinned);
        });
    }
    var x0 = parseDate(DATA.from), x1 = parseDate(DATA.to);
    if (x1 <= x0) { x0 -= DAY; x1 += DAY; }

    var mode = 'game';
    try { if (localStorage.getItem('gsTeamMode') === 'avg5') mode = 'avg5'; } catch (e) {}
    function val(g) { return mode === 'avg5' ? g.avg5 : g.gs; }

    // active = player index being highlighted, activeGame = game index under the cursor (-1 = none), pinned = player index or -1
    var state = { pts: [], active: -1, activeGame: -1, pinned: -1, layer: null, crosshair: null, dots: [] };

    function render() {
        host.textContent = '';
        title.textContent = (mode === 'avg5' ? '5-game average game score' : 'Game score by game') + ' — ' + DATA.label;
        segBtns.forEach(function(b) { b.classList.toggle('on', b.dataset.mode === mode); });
        colorBtns.forEach(function(b) { b.classList.toggle('on', b.dataset.colors === colors); });
        keyEl.hidden = colors !== 'color';
        if (table) table.classList.toggle('gs-colored', colors === 'color');
        var W = host.clientWidth, H = 360;
        var m = { l: 34, r: 52, t: 10, b: 26 };
        var pw = W - m.l - m.r, ph = H - m.t - m.b;
        if (pw <= 50) return;

        var vals = [0, DATA.repl];
        players.forEach(function(p) { p.games.forEach(function(g) { vals.push(val(g)); }); });
        var lo = Math.min.apply(null, vals), hi = Math.max.apply(null, vals);
        var yStep = niceStep(Math.max(hi - lo, 10), 6);
        var y0 = Math.floor(lo / yStep) * yStep, y1 = Math.ceil(hi / yStep) * yStep;
        if (y1 === hi) y1 += yStep;
        var sx = function(t) { return m.l + (t - x0) / (x1 - x0) * pw; };
        var sy = function(v) { return m.t + (y1 - v) / (y1 - y0) * ph; };
        var svg = el('svg', { width: W, height: H, viewBox: '0 0 ' + W + ' ' + H, role: 'img',
            'aria-label': title.textContent + ', ' + fmtDate(x0) + ' to ' + fmtDate(x1) }, host);

        for (var v = y0; v <= y1 + 1e-9; v += yStep) {
            el('line', { x1: m.l, x2: m.l + pw, y1: sy(v), y2: sy(v), class: 'gs-grid' }, svg);
            el('text', { x: m.l - 6, y: sy(v) + 4, 'text-anchor': 'end', class: 'gs-axis-text' }, svg).textContent = Math.round(v * 10) / 10;
        }
        var spanDays = (x1 - x0) / DAY;
        var maxTicks = Math.max(2, Math.floor(pw / 90));
        var stepDays = [1, 2, 3, 7, 14, 28, 56].find(function(s) { return spanDays / s <= maxTicks; }) || 56;
        for (var t = x0; t <= x1 + 1; t += stepDays * DAY) {
            el('text', { x: sx(t), y: H - 6, 'text-anchor': 'middle', class: 'gs-axis-text' }, svg).textContent = fmtDate(t);
        }
        el('line', { x1: m.l, x2: m.l + pw, y1: sy(DATA.repl), y2: sy(DATA.repl), class: 'gs-ref' }, svg);
        el('text', { x: m.l + pw + 6, y: sy(DATA.repl) + 4, class: 'gs-ref-text' }, svg).textContent = 'repl ' + DATA.repl;

        // Every player as a thin line (muted gray, or their own color); a lone game gets a small dot so it isn't invisible
        state.pts = players.map(function(p) {
            var pts = p.games.map(function(g) { return [sx(g.t), sy(val(g))]; });
            var colored = colors === 'color', shape;
            if (pts.length === 1) {
                shape = el('circle', { cx: pts[0][0], cy: pts[0][1], r: colored ? 3 : 2.5, class: colored ? 'gs-ser-dot' : 'gs-bg-dot' }, svg);
                // A dot can't be dashed, so dashed/dotted players' lone games are hollow rings instead
                if (colored && dashOf(p)) { shape.setAttribute('r', 3.5); shape.style.fill = 'var(--surface)'; shape.style.stroke = colorOf(p); shape.style.strokeWidth = '1.75'; }
                else if (colored) shape.style.fill = colorOf(p);
            } else if (pts.length) {
                shape = el('path', { d: pts.map(function(q, i) { return (i ? 'L' : 'M') + q[0] + ',' + q[1]; }).join(''), class: colored ? 'gs-ser' : 'gs-bg' }, svg);
                if (colored) { shape.style.stroke = colorOf(p); if (dashOf(p)) shape.setAttribute('stroke-dasharray', dashOf(p)); }
            }
            return pts;
        });

        state.layer = el('g', {}, svg);
        state.crosshair = el('line', { y1: m.t, y2: m.t + ph, class: 'gs-crosshair', visibility: 'hidden' }, svg);

        var hit = el('rect', { x: m.l, y: 0, width: pw, height: H, fill: 'transparent' }, svg);
        hit.addEventListener('pointermove', function(e) {
            var r = svg.getBoundingClientRect(), px = e.clientX - r.left, py = e.clientY - r.top;
            var best = null, bd = Infinity;
            state.pts.forEach(function(pts, pi) {
                if (state.pinned >= 0 && pi !== state.pinned) return;
                pts.forEach(function(q, gi) {
                    var d = (q[0] - px) * (q[0] - px) + (q[1] - py) * (q[1] - py);
                    if (d < bd) { bd = d; best = [pi, gi]; }
                });
            });
            if (best) setActive(best[0], best[1]);
        });
        hit.addEventListener('pointerleave', function() { clearHover(); });
        hit.addEventListener('click', function() {
            if (state.active < 0) return;
            pin(state.pinned === state.active ? -1 : state.active);
        });

        var keep = [state.active, state.activeGame];
        state.active = -1;
        if (keep[0] >= 0) setActive(keep[0], keep[1]);
    }

    function updateLabel() {
        pinLabel.textContent = '';
        var pi = state.pinned >= 0 ? state.pinned : state.active;
        if (pi < 0) { pinLabel.hidden = true; return; }
        pinLabel.hidden = false;
        pinLabel.appendChild(document.createTextNode((state.pinned >= 0 ? 'Pinned: ' : '') + players[pi].name));
        if (state.pinned >= 0) {
            pinLabel.appendChild(document.createTextNode(' · '));
            var b = document.createElement('button'); b.type = 'button'; b.textContent = 'unpin';
            b.addEventListener('click', function() { pin(-1); });
            pinLabel.appendChild(b);
        }
    }

    function setActive(pi, gi) {
        if (pi !== state.active) {
            if (state.active >= 0) { var prev = rows[players[state.active].id]; if (prev) prev.classList.remove('gs-hl'); }
            state.active = pi;
            state.layer.textContent = '';
            host.classList.toggle('has-active', pi >= 0);
            state.dots = [];
            if (pi >= 0) {
                var pts = state.pts[pi], c = colors === 'color' ? colorOf(players[pi]) : null;
                if (pts.length > 1) {
                    var ln = el('path', { d: pts.map(function(q, i) { return (i ? 'L' : 'M') + q[0] + ',' + q[1]; }).join(''), class: 'gs-line' }, state.layer);
                    if (c) { ln.style.stroke = c; if (dashOf(players[pi])) ln.setAttribute('stroke-dasharray', dashOf(players[pi])); }
                }
                state.dots = pts.map(function(q) {
                    var d = el('circle', { cx: q[0], cy: q[1], r: 4, class: 'gs-dot' }, state.layer);
                    if (c) d.style.fill = c;
                    return d;
                });
                var row = rows[players[pi].id]; if (row) row.classList.add('gs-hl');
            }
            updateLabel();
            markKey();
        }
        if (state.activeGame >= 0 && state.dots[state.activeGame]) state.dots[state.activeGame].classList.remove('active');
        state.activeGame = pi >= 0 ? gi : -1;
        if (state.activeGame < 0 || !state.dots[gi]) {
            state.crosshair.setAttribute('visibility', 'hidden'); tip.hidden = true; return;
        }
        var g = players[pi].games[gi], q = state.pts[pi][gi];
        state.dots[gi].classList.add('active');
        state.layer.appendChild(state.dots[gi]);
        state.crosshair.setAttribute('x1', q[0]); state.crosshair.setAttribute('x2', q[0]);
        state.crosshair.setAttribute('visibility', 'visible');
        tip.textContent = '';
        var name = document.createElement('strong'); name.textContent = players[pi].name;
        tip.appendChild(name);
        tip.appendChild(document.createElement('br'));
        tip.appendChild(document.createTextNode(mode === 'avg5'
            ? g.avg5.toFixed(1) + ' 5-game avg (this game ' + g.gs.toFixed(1) + ')'
            : g.gs.toFixed(1) + ' GmSc'));
        tip.appendChild(document.createElement('br'));
        tip.appendChild(document.createTextNode(fmtDate(g.t) + ' · ' + g.matchup + (g.wl ? ' · ' + g.wl : '')));
        tip.hidden = false;
        var left = host.offsetLeft + q[0] + 12, top = host.offsetTop + q[1] - tip.offsetHeight / 2;
        if (left + tip.offsetWidth > card.clientWidth - 4) left = host.offsetLeft + q[0] - tip.offsetWidth - 12;
        tip.style.left = left + 'px';
        tip.style.top = Math.max(4, top) + 'px';
    }

    // Leaving the chart or a row falls back to the pinned player (if any), with no tooltip
    function clearHover() { setActive(state.pinned, -1); }

    function pin(pi) {
        if (state.pinned >= 0) { var prev = rows[players[state.pinned].id]; if (prev) prev.classList.remove('gs-pinned'); }
        state.pinned = pi;
        if (pi >= 0) { var row = rows[players[pi].id]; if (row) row.classList.add('gs-pinned'); }
        setActive(pi, pi === state.active ? state.activeGame : -1);
        updateLabel();
        markKey();
    }

    // Table rows act as the legend: hover highlights, click (outside the name link) pins
    players.forEach(function(p, pi) {
        var row = rows[p.id]; if (!row) return;
        row.addEventListener('mouseenter', function() { if (!card.hidden && state.pinned < 0) setActive(pi, -1); });
        row.addEventListener('mouseleave', function() { if (!card.hidden) clearHover(); });
        row.addEventListener('click', function(e) {
            if (card.hidden || e.target.closest('a')) return;
            pin(state.pinned === pi ? -1 : pi);
        });
    });

    segBtns.forEach(function(b) {
        b.addEventListener('click', function() {
            if (mode === b.dataset.mode) return;
            mode = b.dataset.mode;
            try { localStorage.setItem('gsTeamMode', mode); } catch (e) {}
            render();
        });
    });
    colorBtns.forEach(function(b) {
        b.addEventListener('click', function() {
            if (colors === b.dataset.colors) return;
            colors = b.dataset.colors;
            try { localStorage.setItem('gsTeamColors', colors); } catch (e) {}
            render();
        });
    });

    function setHidden(h) {
        card.hidden = h; showBtn.hidden = !h;
        try { localStorage.setItem('gsTeamChartHidden', h ? '1' : '0'); } catch (e) {}
        if (!h) render();
    }
    document.getElementById('gs-chart-hide').addEventListener('click', function() { pin(-1); setActive(-1, -1); setHidden(true); });
    showBtn.addEventListener('click', function() { setHidden(false); });
    // Hidden by default; stays shown once the viewer opens it
    var startHidden = true;
    try { startHidden = localStorage.getItem('gsTeamChartHidden') !== '0'; } catch (e) {}
    card.hidden = startHidden; showBtn.hidden = !startHidden;
    if (!startHidden) render();

    var pending = false;
    window.addEventListener('resize', function() {
        if (pending || card.hidden) return;
        pending = true;
        requestAnimationFrame(function() { pending = false; render(); });
    });
})();
</script>
<?php endif; ?>

<footer class="site-footer">
    <a href="https://github.com/smorehouse/nba-stats-history">Source on GitHub</a>
</footer>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Log popup toggle
    var logBtn = document.getElementById('log-btn');
    var logPopup = document.getElementById('log-popup');
    logBtn.addEventListener('click', function(e) {
        e.stopPropagation();
        logPopup.classList.toggle('open');
    });
    document.addEventListener('click', function(e) {
        if (!logPopup.contains(e.target) && e.target !== logBtn) {
            logPopup.classList.remove('open');
        }
    });

    // Theme toggle
    var html = document.documentElement;
    var toggle = document.getElementById('theme-toggle');
    function isDark() {
        return html.getAttribute('data-theme') === 'dark' ||
            (!html.getAttribute('data-theme') && window.matchMedia('(prefers-color-scheme: dark)').matches);
    }
    function updateIcon() { toggle.textContent = isDark() ? '\u2600\uFE0F' : '\uD83C\uDF19'; }
    updateIcon();
    toggle.addEventListener('click', function() {
        var next = isDark() ? 'light' : 'dark';
        html.setAttribute('data-theme', next);
        localStorage.setItem('theme', next);
        updateIcon();
    });

    // Date mode toggle
    var modeFull      = document.getElementById('mode_full');
    var modeDates     = document.getElementById('mode_dates');
    var dateInputs    = document.getElementById('date_inputs');
    var dateModeInput = document.getElementById('date_mode_input');
    function setMode(mode) {
        modeFull.checked  = (mode === 'full_season');
        modeDates.checked = (mode === 'selected_dates');
        dateInputs.classList.toggle('open', mode === 'selected_dates');
        dateModeInput.value = mode;
    }
    modeFull.addEventListener('change',  function() { setMode(this.checked ? 'full_season' : 'selected_dates'); });
    modeDates.addEventListener('change', function() { setMode(this.checked ? 'selected_dates' : 'full_season'); });

    // FFSNBA toggle — auto-submit and show/hide team select
    var ffsnbaToggle = document.getElementById('show_ffsnba');
    var ffsnbaTeam = document.getElementById('ffsnba_team');
    var posFilters = document.getElementById('pos_filters');
    var posBoxes = posFilters ? posFilters.querySelectorAll('input[type="checkbox"]') : [];
    if (ffsnbaToggle && ffsnbaTeam) {
        ffsnbaToggle.addEventListener('change', function() {
            ffsnbaTeam.style.display = this.checked ? '' : 'none';
            if (posFilters) posFilters.style.display = this.checked ? '' : 'none';
            if (!this.checked) {
                ffsnbaTeam.value = '';
                posBoxes.forEach(function(box) { box.checked = false; });
            }
            this.form.submit();
        });
        ffsnbaTeam.addEventListener('change', function() {
            this.form.submit();
        });
        posBoxes.forEach(function(box) {
            box.addEventListener('change', function() { this.form.submit(); });
        });
    }

    // Punt panel toggle
    var puntToggle = document.getElementById('punt_toggle');
    var puntPanel = document.querySelector('.punt-panel');
    if (puntToggle && puntPanel) {
        puntToggle.addEventListener('change', function() {
            puntPanel.classList.toggle('open', this.checked);
            if (!this.checked) {
                puntPanel.querySelectorAll('input[type="checkbox"]').forEach(function(cb) { cb.checked = false; });
            }
        });
    }

    const table = document.getElementById('rankings');
    if (!table) return;
    const tbody = table.querySelector('tbody');
    const headers = table.querySelectorAll('th.sortable');
    let currentCol = null;
    let ascending = false;

    headers.forEach(function(th) {
        th.addEventListener('click', function() {
            const col = parseInt(th.dataset.col);
            const type = th.dataset.type;

            if (currentCol === col) {
                ascending = !ascending;
            } else {
                ascending = type === 'str'; // strings default asc, numbers default desc
                currentCol = col;
            }

            headers.forEach(function(h) { h.classList.remove('sort-asc', 'sort-desc'); });
            th.classList.add(ascending ? 'sort-asc' : 'sort-desc');

            const rows = Array.from(tbody.querySelectorAll('tr'));
            rows.sort(function(a, b) {
                let aVal = a.cells[col].textContent.trim();
                let bVal = b.cells[col].textContent.trim();

                if (type === 'num') {
                    aVal = parseFloat(aVal.replace(/[%+$M,]/g, '')) || 0;
                    bVal = parseFloat(bVal.replace(/[%+$M,]/g, '')) || 0;
                    return ascending ? aVal - bVal : bVal - aVal;
                } else {
                    return ascending
                        ? aVal.localeCompare(bVal)
                        : bVal.localeCompare(aVal);
                }
            });

            rows.forEach(function(row) { tbody.appendChild(row); });
        });
    });
});
</script>
</body>
</html>
