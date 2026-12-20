<?php

declare(strict_types=1);

use Aprog\Prg;

require __DIR__ . '/../vendor/autoload.php';

function equal(string $expected, string $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException("Очікувалося:\n$expected\nОтримано:\n$actual");
    }
}

function rejects(callable $run): void
{
    try {
        $run();
    } catch (InvalidArgumentException) {
        return;
    }

    throw new RuntimeException('Очікувалася помилка формату');
}

$project = '{"project":{"name":"My format","version":"first version","params":{"name":"first param","version":"second param"}}}';
$expected = "PRG1\n\nproject:\n\tname:My format\n\tversion:first version\n\tparams:\n\t\tname:first param\n\t\tversion:second param";
equal($expected, Prg::fromJson($project));
equal($project, Prg::toJson($expected));
$encoded = prg($project)->enc();
equal($expected, (string) $encoded);
equal($project, (string) prg($expected)->dec());
equal($project, (string) prg($encoded)->dec());

$base = tempnam(sys_get_temp_dir(), 'aprog-prg-test-');
$path = $base . '.prg';
$uppercase = $base . '-upper.PRG';
try {
    equal($expected, prg($project)->enc()->file($base));
    equal($expected, file_get_contents($path));
    equal($expected, prg($project)->enc()->file($path));
    equal($expected, file_get_contents($path));
    equal($expected, prg($project)->enc()->file($uppercase));
    equal($expected, file_get_contents($uppercase));
    if (file_exists($path . '.prg') || file_exists($uppercase . '.prg')) {
        throw new RuntimeException('Розширення PRG не повинно додаватися двічі');
    }
    equal($project, (string) prg()->file($path)->dec());
    $fromFile = prg()->file($path)->dec()->toArray();
    equal('My format', $fromFile['project']['name']);
    try {
        $encoded->file($path . '/project.prg');
        throw new LogicException('Очікувалася помилка запису файла');
    } catch (RuntimeException) {
        equal($expected, file_get_contents($path));
    }
    try {
        prg()->file($path . '/missing.prg')->dec();
        throw new LogicException('Очікувалася помилка читання файла');
    } catch (RuntimeException) {
        equal($project, (string) prg()->file($path)->dec());
    }
} finally {
    foreach ([$base, $path, $uppercase, $path . '.prg', $uppercase . '.prg'] as $temporary) {
        if (is_file($temporary)) {
            unlink($temporary);
        }
    }
}

$values = prg(prg('{"items":[1,true,null],"large":900719925474099312345}')->enc())->dec();
if ($values->toArray() !== ['items' => [1, true, null], 'large' => '900719925474099312345']) {
    throw new RuntimeException('Декодер мав повернути асоціативний масив без округлення великого цілого числа');
}
$scalar = prg(prg('42')->enc())->dec();
equal('42', (string) $scalar);
try {
    $scalar->toArray();
    throw new RuntimeException('Очікувалася помилка для кореневого скаляра');
} catch (UnexpectedValueException) {
}

$catalog = '{"catalog":[{"product_name":"Настільна лампа"},{"product_name":"Настільна лампа"}]}';
$expected = "PRG1\n1=Настільна лампа\n2=product_name\n\ncatalog:\n\t-:\n\t\t@2:@1\n\t-:\n\t\t@2:@1";
equal($expected, Prg::fromJson($catalog));
equal($catalog, Prg::toJson(str_replace("\n", "\r\n", $expected) . "\r\n"));

$json = <<<'JSON'
{"=x":900719925474099312345,"-":-0,"@1":1e+999,"":0.1200,"a:b":" true ","1":"true","__proto__":{},"a":[[],{},null,false,"line\nline","\ud800x𝕏","a:b"],"\u0000":"Київ"}
JSON;
equal($json, Prg::toJson(Prg::fromJson($json)));
equal('"\ud800𝕏/"', Prg::toJson(Prg::fromJson('"\uD800\uD835\uDD4F\/"')));
$deep = str_repeat('[', 256) . '1' . str_repeat(']', 256);
equal($deep, Prg::toJson(Prg::fromJson($deep)));
rejects(static fn () => Prg::fromJson("[$deep]"));
rejects(static fn () => Prg::fromJson('{"a":1,"\u0061":2}'));
rejects(static fn () => Prg::fromJson('[1,]'));
rejects(static fn () => Prg::fromJson("\xFF"));
rejects(static fn () => Prg::toJson("PRG1\n\nkey:@99"));
rejects(static fn () => Prg::toJson("PRG1\n1=a\n\n@1:1\na:2"));

equal("PRG2\n\n{\"name\":\"Ola\"}", Prg::fromJson('{"name":"Ola"}', 2));
equal($json, Prg::toJson(Prg::fromJson($json, 2)));
equal($deep, Prg::toJson(Prg::fromJson($deep, 2)));

$row = '{"product_name":"Настільна лампа","unit_price":470}';
$json = '[' . implode(',', array_fill(0, 4, $row)) . ']';
$prg2 = "PRG2\n#1=[\"product_name\",\"unit_price\"]\n@1=\"Настільна лампа\"\n\n#1{[@1,@1,@1,@1],[470,470,470,470]}";
equal($prg2, (string) prg($json)->enc(2));
equal($json, (string) prg($prg2)->dec());
equal($json, Prg::toJson(str_replace("\n", "\r\n", $prg2) . "\r\n"));
equal('[{"id":1}]', Prg::toJson("PRG2\n#1= [ \"id\" ] \n\n#1{[1]}"));

$base = tempnam(sys_get_temp_dir(), 'aprog-prg2-test-');
try {
    prg($json)->enc(2)->file($base);
    equal($json, (string) prg()->file($base . '.prg')->dec());
} finally {
    unlink($base);
    if (is_file($base . '.prg')) {
        unlink($base . '.prg');
    }
}

foreach ([
    "PRG2\n@1=\"a\"\n\n{@1:1,\"a\":2}",
    "PRG2\n\n@1",
    "PRG2\n\n#1{[1]}",
    "PRG2\n#1=[\"a\",\"a\"]\n\n[]",
    "PRG2\n#1=[\"a\",\"b\"]\n\n#1{[1],[2,3]}",
    "PRG2\n#1=[\"a\"]\n\n#1{[]}",
    "PRG2\n#1=[\"a\"]\n\n#1{[1],[2]}",
    "PRG2\n@1= \"a\"\n\n@1",
    "PRG2\n@1=\"a\"\n@1=\"b\"\n\nnull",
    "PRG2\n#1=[\"a\"]\n\n" . str_repeat('[', 255) . '#1{[1]}' . str_repeat(']', 255),
] as $invalid) {
    rejects(static fn () => Prg::toJson($invalid));
}

echo "Перевірки PRG1 і PRG2 пройшли.\n";
