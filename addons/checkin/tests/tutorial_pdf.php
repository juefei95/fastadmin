<?php
require dirname(__DIR__) . '/library/TutorialPdf.php';

use addons\checkin\library\TutorialPdf;

$fixture = dirname(__DIR__, 3) . '/public/uploads/checkin/usage_tutorial.pdf';
$directory = sys_get_temp_dir() . '/checkin-tutorial-test-' . bin2hex(random_bytes(8));
mkdir($directory);
$source = $directory . '/source.pdf';
$target = $directory . '/usage_tutorial.pdf';
$publisher = new TutorialPdf($directory);

function expectRejected($publisher, $source, $name, $target, $oldHash)
{
    try {
        $publisher->publish($source, $name);
    } catch (RuntimeException $e) {
        if (hash_file('sha256', $target) !== $oldHash) throw new RuntimeException('Invalid upload replaced the published PDF');
        return;
    }
    throw new RuntimeException('Invalid upload was accepted: ' . $name);
}

try {
    if (!is_file($fixture)) throw new RuntimeException('Place a real tutorial PDF at public/uploads/checkin/usage_tutorial.pdf before running this test');
    copy($fixture, $source);
    $publisher->publish($source, '教程.PDF');
    if (hash_file('sha256', $source) !== hash_file('sha256', $target)) throw new RuntimeException('Upload changed PDF bytes');
    // Exercise replacement of an existing file, including on Windows.
    file_put_contents($target, 'previous tutorial');
    $publisher->publish($source, 'updated.pdf');
    $oldHash = hash_file('sha256', $target);
    if ($oldHash !== hash_file('sha256', $source)) throw new RuntimeException('Replacement did not publish the new PDF');
    expectRejected($publisher, $source, 'tutorial.php', $target, $oldHash);
    file_put_contents($source, '<html>not a PDF</html>');
    expectRejected($publisher, $source, 'fake.pdf', $target, $oldHash);
    file_put_contents($source, '%PDF-1.7 truncated');
    expectRejected($publisher, $source, 'truncated.pdf', $target, $oldHash);
    file_put_contents($source, '');
    expectRejected($publisher, $source, 'empty.pdf', $target, $oldHash);
    $handle = fopen($source, 'wb'); ftruncate($handle, TutorialPdf::MAX_SIZE + 1); fclose($handle);
    expectRejected($publisher, $source, 'large.pdf', $target, $oldHash);
    if (glob($directory . '/.tutorial-*')) throw new RuntimeException('Temporary files were left behind');
    echo "PASS: publish, replace, invalid uploads, preserve previous PDF, cleanup\n";
} finally {
    foreach (glob($directory . '/*') as $file) unlink($file);
    foreach (glob($directory . '/.tutorial-*') as $file) unlink($file);
    rmdir($directory);
}
