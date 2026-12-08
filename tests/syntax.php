<?php
$root = dirname(__DIR__);
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
$fail = 0;
foreach ($it as $f) {
    if (!$f->isFile() || $f->getExtension() !== 'php') continue;
    try {
        token_get_all(file_get_contents($f->getPathname()), TOKEN_PARSE);
        echo "OK ", substr($f->getPathname(), strlen($root) + 1), "\n";
    } catch (ParseError $e) {
        $fail++;
        echo "FAIL ", $f->getPathname(), ":", $e->getLine(), " ", $e->getMessage(), "\n";
    }
}
exit($fail ? 1 : 0);
