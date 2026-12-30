<?php

declare(strict_types=1);

use App\Core\HttpException;
use App\Services\S3\ObjectKey;

$keys = new ObjectKey('s3rval');
$refused = static function (Closure $call): void {
    try {
        $result = $call();
    } catch (HttpException $e) {
        same(400, $e->status);

        return;
    }

    throw new RuntimeException('accepted: ' . var_export($result, true));
};

return [
    'key: results are always under the prefix' => static function () use ($keys): void {
        same('s3rval/a/b.txt', $keys->object('a/b.txt'));
        same('s3rval/', $keys->folder(''));
        same('s3rval/a/', $keys->folder('a/'));
        same('s3rval/a/', $keys->folder('a'));
        same('s3rval/a/ph', $keys->search('a/', 'ph'));
    },

    'key: unsafe paths are refused' => static function () use ($keys, $refused): void {
        foreach (['', '/', '/a', 'a/', 'a//b', '..', '../x', 'a/../b', './a', "a\nb", "a\n", "a\0", "\xFF", str_repeat('a', 1018)] as $path) {
            $refused(static fn (): string => $keys->object($path));
        }
        foreach (['/', 'a//', '../', 'a/../b/'] as $path) {
            $refused(static fn (): string => $keys->folder($path));
        }
        foreach (['a/b', '../', "a\n"] as $query) {
            $refused(static fn (): string => $keys->search('', $query));
        }
    },

    'key: the 1024 byte limit includes the prefix' => static fn () => same(1024, strlen($keys->object(str_repeat('a', 1017)))),

    'key: keys outside the prefix are not relative' => static function () use ($keys): void {
        same('a/b.txt', $keys->relative('s3rval/a/b.txt'));
        same('a/', $keys->relative('s3rval/a/'));
        same(null, $keys->relative('s3rval-other/a.txt'));
        same(null, $keys->relative('other/a.txt'));
        same(null, $keys->relative('s3rval/a//b.txt'));
        same(null, $keys->relative('s3rval/'));
    },

    'key: an empty prefix covers the whole bucket' => static function () use ($refused): void {
        $keys = new ObjectKey('');
        same('', $keys->folder(''));
        same('2022/', $keys->folder('2022/'));
        same('2022/a.txt', $keys->object('2022/a.txt'));
        same('20', $keys->search('', '20'));
        same('a.txt', $keys->child('', 'a.txt'));
        same('2022/a.txt', $keys->child('2022/', 'a.txt'));
        same('2022/', $keys->relative('2022/'));
        same('a.txt', $keys->relative('a.txt'));
        same(null, $keys->relative('/a.txt'));
        foreach (['', '/a', '../a', 'a//b'] as $path) {
            $refused(static fn (): string => $keys->object($path));
        }
    },
];
