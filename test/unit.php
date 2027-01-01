#!/usr/bin/env php
<?php
/**
 * Non-interactive unit test suite for PCon.
 *
 * Runs with strict error/deprecation reporting so PHP 8.2-8.4 deprecations
 * fail the suite immediately.
 *
 * @package pcon
 * @author  chrisputnam9
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

$test_failures = [];
$test_count = 0;

set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline): bool {
    if (!(error_reporting() & $errno)) {
        return false;
    }
    throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
});

/**
 * Simple assertion helper.
 *
 * @param boolean $condition Condition expected to be true.
 * @param string  $message   Assertion description.
 *
 * @return void
 */
function assert_true(bool $condition, string $message): void
{
    global $test_count, $test_failures;
    $test_count++;
    if (!$condition) {
        $test_failures[] = "FAIL: $message";
        fwrite(STDERR, "FAIL: $message\n");
    }
}

/**
 * Simple equality assertion helper.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @param string $message  Assertion description.
 *
 * @return void
 */
function assert_same($expected, $actual, string $message): void
{
    assert_true(
        $expected === $actual,
        $message . " (expected " . var_export($expected, true) . ", got " . var_export($actual, true) . ")"
    );
}

define('ERRORS', false);
define('PACKAGED', false);
$__no_direct_run__ = true;

require_once __DIR__ . '/../src/console_abstract.php';
require_once __DIR__ . '/../src/pcon.php';

/**
 * Test harness subclass exposing protected state for deterministic unit tests.
 */
class PCon_Test_Harness extends Console_Abstract
{
    public const VERSION = '0.0.1-test';
    public const SHORTNAME = 'pcon-test-harness';

    public $recorded_errors = [];

    public function setTestState(array $state): void
    {
        foreach ($state as $prop => $val) {
            $this->$prop = $val;
        }
    }

    public function runCheckRequirementsAfterConfigLoad(array $problems = []): void
    {
        $this->checkRequirementsAfterConfigLoad($problems);
    }

    public function error($data, $code = 500, ?bool $prompt_to_continue = false)
    {
        $this->recorded_errors[] = [
            'data' => $data,
            'code' => $code,
            'prompt' => $prompt_to_continue,
        ];
    }
}

// ---------------------------------------------------------------------------
// 1. Issue #8: Windows livefilter handling
// ---------------------------------------------------------------------------
$tool = new PCon_Test_Harness();

assert_same(true, $tool->isLivefilterEnabled('enabled'), 'livefilter=enabled is enabled');
assert_same(true, $tool->isLivefilterEnabled('autoenter'), 'livefilter=autoenter is enabled');
assert_same(true, $tool->isLivefilterEnabled(true), 'livefilter=true is enabled');
assert_same(false, $tool->isLivefilterEnabled('disabled'), 'livefilter=disabled is disabled');
assert_same(false, $tool->isLivefilterEnabled('DISABLED'), 'livefilter=DISABLED is disabled');
assert_same(false, $tool->isLivefilterEnabled(' disabled '), 'livefilter=" disabled " is disabled');
assert_same(false, $tool->isLivefilterEnabled(false), 'livefilter=false is disabled');
assert_same(false, $tool->isLivefilterEnabled('false'), 'livefilter="false" is disabled');
assert_same(false, $tool->isLivefilterEnabled(''), 'livefilter="" is disabled');

// Windows + livefilter='disabled' must NOT report an error
$tool->recorded_errors = [];
$tool->setTestState([
    'is_windows' => true,
    'livefilter' => 'disabled',
    'config_file' => '/tmp/config.hjson',
]);
$tool->runCheckRequirementsAfterConfigLoad();
assert_same(0, count($tool->recorded_errors), 'Windows with livefilter="disabled" should have no requirement errors');

// Windows + livefilter=false must NOT report an error
$tool->recorded_errors = [];
$tool->setTestState([
    'is_windows' => true,
    'livefilter' => false,
]);
$tool->runCheckRequirementsAfterConfigLoad();
assert_same(0, count($tool->recorded_errors), 'Windows with livefilter=false should have no requirement errors');

// Windows + livefilter='enabled' MUST report an error
$tool->recorded_errors = [];
$tool->setTestState([
    'is_windows' => true,
    'livefilter' => 'enabled',
]);
$tool->runCheckRequirementsAfterConfigLoad();
assert_same(1, count($tool->recorded_errors), 'Windows with livefilter="enabled" should report requirement error');
assert_true(
    strpos((string) $tool->recorded_errors[0]['data'], 'Livefilter is not supported on Windows') !== false,
    'Windows livefilter error mentions Windows'
);

// ---------------------------------------------------------------------------
// 2. Issue #9: userA -> su - userB -> sudo config ownership
// ---------------------------------------------------------------------------
$orig_sudo_user_server = $_SERVER['SUDO_USER'] ?? null;
$orig_sudo_user_env = getenv('SUDO_USER');

// Non-root user: no chown
unset($_SERVER['SUDO_USER']);
putenv('SUDO_USER');
$tool->setTestState([
    'running_as_root' => false,
    'logged_in_user' => 'userA',
    'logged_in_as_root' => false,
]);
assert_same('', $tool->getConfigOwner(), 'Non-root run should not chown');

// userA -> su - userB -> sudo: SUDO_USER=userB, logname=userA => owner must be userB
$_SERVER['SUDO_USER'] = 'userB';
putenv('SUDO_USER=userB');
$tool->setTestState([
    'running_as_root' => true,
    'logged_in_user' => 'userA',
    'logged_in_as_root' => false,
]);
assert_same('userB', $tool->getConfigOwner(), 'su - userB -> sudo must pick SUDO_USER (userB), not logname (userA)');

// root -> sudo (SUDO_USER=root): no chown
$_SERVER['SUDO_USER'] = 'root';
putenv('SUDO_USER=root');
assert_same('', $tool->getConfigOwner(), 'SUDO_USER=root should not chown');

// Direct root shell (su - without sudo, SUDO_USER empty): no chown even if logname=userA
unset($_SERVER['SUDO_USER']);
putenv('SUDO_USER');
$tool->setTestState([
    'running_as_root' => true,
    'logged_in_user' => 'userA',
    'logged_in_as_root' => false,
]);
assert_same('', $tool->getConfigOwner(), 'Root without SUDO_USER should not chown root config to logname');

// Restore environment
if ($orig_sudo_user_server !== null) {
    $_SERVER['SUDO_USER'] = $orig_sudo_user_server;
} else {
    unset($_SERVER['SUDO_USER']);
}
if ($orig_sudo_user_env !== false) {
    putenv('SUDO_USER=' . $orig_sudo_user_env);
} else {
    putenv('SUDO_USER');
}

// ---------------------------------------------------------------------------
// 3. Issue #10: PHP 8.4 compatibility & core helpers
// ---------------------------------------------------------------------------
// Command_Visual_List multiselect property declaration (no dynamic property deprecation)
$visual_list = new Command_Visual_List($tool, ['alpha', 'beta'], [
    'multiselect' => true,
    'reload_function' => function () {
        return ['alpha', 'beta'];
    },
]);
assert_same(true, $visual_list->multiselect, 'Command_Visual_List sets multiselect without dynamic property deprecation');
assert_same(0, $visual_list->getFocusedKey(), 'Command_Visual_List initial focused key is 0');
assert_same('alpha', $visual_list->getFocusedValue(), 'Command_Visual_List initial focused value is alpha');

// HJSON round-trip
$sample_data = ['livefilter' => 'disabled', 'count' => 42, 'flag' => true];
$encoded = $tool->json_encode($sample_data);
$decoded = $tool->json_decode($encoded, true);
assert_same('disabled', $decoded['livefilter'], 'HJSON round-trip preserves string');
assert_same(42, $decoded['count'], 'HJSON round-trip preserves integer');
assert_same(true, $decoded['flag'], 'HJSON round-trip preserves boolean');

// Parsedown smoke test
$parsedown = new Parsedown();
$html = $parsedown->text("**hello** `world`");
assert_true(strpos($html, '<strong>hello</strong>') !== false, 'Parsedown renders bold markdown cleanly');

// Path shortening & interpretation (strings and arrays)
$tool->setTestState(['home_dir' => '/home/testuser']);
assert_same('~/docs/file.txt', $tool->shortenPath('/home/testuser/docs/file.txt'), 'shortenPath shortens string');
assert_same('/home/testuser/docs/file.txt', $tool->interpretPath('~/docs/file.txt'), 'interpretPath expands string');
assert_same(
    ['~/a', '/var/tmp/b'],
    $tool->shortenPath(['/home/testuser/a', '/var/tmp/b']),
    'shortenPath handles arrays'
);
assert_same(
    ['/home/testuser/a', '/var/tmp/b'],
    $tool->interpretPath(['~/a', '/var/tmp/b']),
    'interpretPath handles arrays'
);

// prepArg helpers
assert_same('hello', $tool->prepArg('  hello  ', 'default'), 'prepArg trims strings');
assert_same('default', $tool->prepArg('', 'default'), 'prepArg falls back to default on empty string');
assert_same(true, $tool->prepArg('true', false, 'boolean'), 'prepArg parses boolean true');
assert_same(false, $tool->prepArg('false', true, 'boolean'), 'prepArg parses boolean false');

// PCon version constant
assert_same('1.8.0', PCon::VERSION, 'PCon::VERSION is 1.8.0');

if (!empty($test_failures)) {
    fwrite(STDERR, "\n" . count($test_failures) . " of $test_count assertions failed.\n");
    exit(1);
}

echo "OK: $test_count assertions passed on PHP " . PHP_VERSION . "\n";
exit(0);
