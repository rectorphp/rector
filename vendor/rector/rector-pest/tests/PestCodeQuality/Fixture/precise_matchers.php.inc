<?php

it('reads clearly', function (array $items, array $expected, string $code, bool $isActive) {
    expect(count($items) === count($expected))->toBeTrue();
    expect(count($items) === 2)->toBeTrue();
    expect(preg_match('/^\d+$/', $code) === 1)->toBeTrue();
    expect(is_string($code) === true)->toBeTrue();
    expect($isActive === false)->toBeTrue();
    expect(! $isActive)->not->toBeTrue();
})->skip(PHP_OS_FAMILY === 'Windows');

?>
-----
<?php

it('reads clearly', function (array $items, array $expected, string $code, bool $isActive) {
    expect($items)->toHaveSameSize($expected);
    expect($items)->toHaveCount(2);
    expect($code)->toMatch('/^\d+$/');
    expect($code)->toBeString();
    expect($isActive)->toBeFalse();
    expect($isActive)->toBeTrue();
})->skipOnWindows();

?>
