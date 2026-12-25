<?php
declare(strict_types=1);

// Load the same shared Finance helpers as the deployed module without running
// the request dispatcher or touching the production storage directory.
$hosted = file_get_contents(__DIR__.'/../../hosting/index.php');
$boundary = strpos($hosted, '/* Sloy CRM:');
if ($boundary === false) throw new RuntimeException('Sloy block not found');
eval(substr($hosted, 5, $boundary - 5));
foreach (['support', 'views', 'crm'] as $name) require __DIR__.'/../server/'.$name.'.php';

function expectSloy(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function rejectsSloy(callable $fn): bool {
    try { $fn(); } catch (InvalidArgumentException $e) { return true; }
    return false;
}

$uid = str_repeat('a', 32);
$order = str_repeat('b', 32);
expectSloy(sloyId($uid) && !sloyId('../other'), 'ID validation');
expectSloy(sloyUrl($order, $uid) === '/finance/?sloy=1&owner='.$uid.'&order='.$order, 'Order URL');
expectSloy(sloyUrl() === '/finance/?sloy=1', 'Home URL');
expectSloy(sloyEsc('<tag>') === '&lt;tag&gt;' && sloyEsc([]) === '', 'Escaping');
$_POST = ['value'=>' 12.5 ', 'bad'=>'-1', 'array'=>[]];
expectSloy(sloyNumber('value') === '12.5', 'Number parsing');
expectSloy(rejectsSloy(fn() => sloyNumber('bad')), 'Negative number rejected');
expectSloy(rejectsSloy(fn() => sloyText('array')), 'Array rejected');
expectSloy(sloyNumber('missing') === '', 'Optional number');
expectSloy(sloyDefaults()['status'] === 'new', 'Default order status');
$_SESSION = ['csrf'=>str_repeat('c', 64)];
expectSloy(strpos(sloyHidden('save', '2'), 'name="sloy_csrf"') !== false, 'CSRF field');
expectSloy(strpos(sloyHidden('save', '2'), 'name="revision" value="2"') !== false, 'Revision field');
expectSloy(strpos(sloyCalculator(), 'data-personal-form') !== false, 'Personal calculator');
expectSloy(strpos(sloyCalculator(), 'data-joint-form') !== false, 'Joint calculator');
expectSloy(function_exists('sloyCRM'), 'CRM entry point');

$private = sys_get_temp_dir().'/sloy-module-test-'.bin2hex(random_bytes(8));
mkdir($private, 0700);
try {
    $root = sloyRoot($private, $uid, true);
    expectSloy($root === $private.'/user-'.$uid.'/sloy' && is_dir($root), 'Private storage location');
    expectSloy(!file_exists($private.'/user-'.$uid.'/state.json'), 'Finance data untouched');
} finally {
    if (isset($root) && is_dir($root)) rmdir($root);
    if (is_dir($private.'/user-'.$uid)) rmdir($private.'/user-'.$uid);
    rmdir($private);
}
echo "Sloy server tests passed.\n";
