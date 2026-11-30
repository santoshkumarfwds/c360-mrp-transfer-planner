<?php

/**
 * Fake Anthropic Messages endpoint for tests (run with `php -S 127.0.0.1:<port> fake_anthropic.php`).
 *
 * The first path segment picks the scenario, e.g. base URL http://127.0.0.1:8099/happy.
 * Each request body is saved to <state dir>/<scenario>-<n>.json so tests can inspect it.
 *
 * Scenarios:
 *   happy      turn 1: gaps + available workers tool calls; turn 2: submit_proposals (one valid, one invented worker)
 *   refusal    stop_reason "refusal"
 *   truncated  stop_reason "max_tokens"
 *   noSubmit   stop_reason "end_turn" with text only
 *   loop       always asks for get_site_distances (never submits)
 *   error500   HTTP 500
 */
$state    = getenv('FAKE_ANTHROPIC_STATE') ?: sys_get_temp_dir() . '/fake-anthropic';
@mkdir($state, 0777, true);
$path     = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
$scenario = explode('/', $path)[0] ?: 'happy';
$counter  = "$state/$scenario.count";
$n        = (int) @file_get_contents($counter);
file_put_contents($counter, (string) ($n + 1));
file_put_contents("$state/$scenario-$n.json", file_get_contents('php://input'));

header('Content-Type: application/json');
$usage = ['input_tokens' => 100, 'output_tokens' => 20, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0];
$msg   = static fn (string $stop, array $content) => json_encode([
    'id' => "msg_{$scenario}_$n", 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
    'stop_reason' => $stop, 'stop_sequence' => null, 'usage' => $usage, 'content' => $content,
]);
$tool  = static fn (string $id, string $name, array|object $input) => ['type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => $input];

switch ($scenario) {
    case 'happy':
        echo $n === 0
            ? $msg('tool_use', [
                ['type' => 'text', 'text' => 'Reading live data.'],
                $tool('tu_1', 'get_deployment_gaps', new stdClass()),
                $tool('tu_2', 'get_available_workers', ['project' => 'HTL2', 'trade' => 'Mason', 'limit' => 14]),
            ])
            : $msg('tool_use', [$tool('tu_3', 'submit_proposals', ['proposals' => [
                ['from' => 'HTL2', 'to' => 'ELW', 'trade' => 'Mason', 'worker_ids' => ['W-10210', 'W-10211'], 'reason' => 'Hartland II surplus to Elwood shortfall.'],
                ['from' => 'HTL2', 'to' => 'ELW', 'trade' => 'Mason', 'worker_ids' => ['W-99999'], 'reason' => 'Invented worker.'],
                ['from' => 'NOPE', 'to' => 'ELW', 'trade' => 'Mason', 'worker_ids' => ['W-10212'], 'reason' => 'Invented project.'],
            ]])]);
        break;

    case 'refusal':
        echo $msg('refusal', []);
        break;

    case 'truncated':
        echo $msg('max_tokens', [['type' => 'text', 'text' => 'Partial']]);
        break;

    case 'noSubmit':
        echo $msg('end_turn', [['type' => 'text', 'text' => 'Here are my thoughts, but no tool call.']]);
        break;

    case 'loop':
        echo $msg('tool_use', [$tool("tu_$n", 'get_site_distances', new stdClass())]);
        break;

    case 'error500':
        http_response_code(500);
        echo json_encode(['type' => 'error', 'error' => ['type' => 'api_error', 'message' => 'Internal server error']]);
        break;
}
