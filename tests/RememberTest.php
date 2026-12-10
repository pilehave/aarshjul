<?php
declare(strict_types=1);

// --- Remember ("Husk mig på denne enhed") ---

test('En gyldig cookie deles i selector og validator', function () {
    $selector = str_repeat('a1', 12);
    $validator = str_repeat('f0', 32);
    assert_same([$selector, $validator], Remember::parse("$selector:$validator"));
});

test('Cookies i forkert format afvises uden databaseopslag', function () {
    $s = str_repeat('a', 24);
    $v = str_repeat('b', 64);
    foreach (['', ':', $s, "$s:", ":$v", "$s$v", "$s:$v:", "$s:{$v}0", substr($s, 1) . ":$v",
              strtoupper($s) . ":$v", "$s:" . str_repeat('g', 64), " $s:$v", "$s:$v\n"] as $bad) {
        assert_same(null, Remember::parse($bad), var_export($bad, true));
    }
});

test('Uden cookie er enheden ikke husket og logges ikke ind', function () {
    unset($_COOKIE[Remember::COOKIE]);
    assert_true(!Remember::active());
    assert_same(null, Remember::restore());
});
