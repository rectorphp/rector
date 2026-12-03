<?php

pest()->theme()->compact();

it('creates admins')
    ->tap(fn () => $this->artisan('user:create --admin'))
    ->assertDatabaseHas('users', ['id' => 1]);

test('has methods', function () {
    $object = new \stdClass();

    expect($object)->toHaveMethod('method');
})->coversNothing();

?>
-----
<?php

pest()->printer()->compact();

it('creates admins')
    ->defer(fn () => $this->artisan('user:create --admin'))
    ->assertDatabaseHas('users', ['id' => 1]);

test('has methods', function () {
    $object = new \stdClass();

    expect($object::class)->toHaveMethod('method');
});

?>
