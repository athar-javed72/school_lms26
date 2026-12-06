<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Modules\Core\Casts\MoneyCast;
use Modules\Core\Money\Currency;
use Modules\Core\Money\CurrencyMismatchException;
use Modules\Core\Money\Money;

it('creates money with PKR default and round-trips decimal strings without floats', function (): void {
    $money = Money::fromDecimalString('8500.50');

    expect($money->currency->code)->toBe('PKR')
        ->and($money->amount)->toBe(850050)
        ->and($money->toDecimalString())->toBe('8500.50');

    expect(Money::fromDecimalString('0')->toDecimalString())->toBe('0.00')
        ->and(Money::fromDecimalString('-0.00')->isZero())->toBeTrue()
        ->and(Money::fromDecimalString('.75')->toDecimalString())->toBe('0.75')
        ->and(Money::fromDecimalString('-500.25')->toDecimalString())->toBe('-500.25')
        ->and(Money::fromDecimalString('10.005')->toDecimalString())->toBe('10.01')
        ->and(Money::fromDecimalString('10.004')->toDecimalString())->toBe('10.00');
});

it('rejects invalid decimal strings', function (): void {
    expect(fn () => Money::fromDecimalString('1,000.00'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Money::fromDecimalString('1e5'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Money::fromDecimalString('abc'))->toThrow(InvalidArgumentException::class);
});

it('adds and subtracts money accurately', function (): void {
    $a = Money::fromDecimalString('8500.00');
    $b = Money::fromDecimalString('1500.75');

    expect($a->add($b)->toDecimalString())->toBe('10000.75')
        ->and($a->subtract($b)->toDecimalString())->toBe('6999.25')
        ->and($b->subtract($a)->toDecimalString())->toBe('-6999.25');
});

it('multiplies by integers and decimal strings with half-up rounding', function (): void {
    $base = Money::fromDecimalString('100.05');

    expect($base->multiply(3)->toDecimalString())->toBe('300.15')
        ->and($base->multiply('0.125')->toDecimalString())->toBe('12.51')
        ->and($base->multiply('.5')->toDecimalString())->toBe('50.03')
        ->and($base->negate()->multiply('0.125')->toDecimalString())->toBe('-12.51')
        ->and(Money::fromDecimalString('10.00')->multiply('0.0005')->toDecimalString())->toBe('0.01')
        ->and(Money::fromDecimalString('10.00')->multiply('0.0004')->toDecimalString())->toBe('0.00')
        ->and(Money::fromDecimalString('100.00')->multiply('0')->isZero())->toBeTrue();
});

it('allocates money by ratios without losing paisa', function (): void {
    $hundred = Money::fromDecimalString('100.00');
    $parts = $hundred->allocate([1, 1, 1]);

    expect(array_map(static fn (Money $m): string => $m->toDecimalString(), $parts))
        ->toBe(['33.34', '33.33', '33.33']);

    $sum = array_reduce(
        $parts,
        static fn (Money $carry, Money $part): Money => $carry->add($part),
        Money::zero(),
    );
    expect($sum->equals($hundred))->toBeTrue();

    $fivePaisa = Money::fromDecimalString('0.05')->allocateEqual(3);
    expect(array_map(static fn (Money $m): string => $m->toDecimalString(), $fivePaisa))
        ->toBe(['0.02', '0.02', '0.01']);

    $weighted = $hundred->allocate([0, 1, 1, 1]);
    expect(array_map(static fn (Money $m): string => $m->toDecimalString(), $weighted))
        ->toBe(['0.00', '33.34', '33.33', '33.33']);

    $negative = Money::fromDecimalString('-100.00')->allocateEqual(3);
    expect(array_map(static fn (Money $m): string => $m->toDecimalString(), $negative))
        ->toBe(['-33.34', '-33.33', '-33.33']);
});

it('compares money and checks sign predicates', function (): void {
    $zero = Money::zero();
    $positive = Money::fromDecimalString('250.00');
    $negative = Money::fromDecimalString('-250.00');

    expect($zero->isZero())->toBeTrue()
        ->and($zero->isPositive())->toBeFalse()
        ->and($zero->isNegative())->toBeFalse()
        ->and($positive->isPositive())->toBeTrue()
        ->and($negative->isNegative())->toBeTrue()
        ->and($negative->abs()->equals($positive))->toBeTrue()
        ->and($positive->negate()->equals($negative))->toBeTrue()
        ->and($positive->compare($negative))->toBe(1)
        ->and($negative->compare($positive))->toBe(-1)
        ->and($positive->compare(Money::of(25000)))->toBe(0);
});

it('throws CurrencyMismatchException when mixing currencies', function (): void {
    $pkr = Money::fromDecimalString('100.00', Currency::pkr());
    $usd = Money::fromDecimalString('100.00', 'USD');

    expect(fn () => $pkr->add($usd))->toThrow(CurrencyMismatchException::class)
        ->and(fn () => $pkr->subtract($usd))->toThrow(CurrencyMismatchException::class)
        ->and(fn () => $pkr->compare($usd))->toThrow(CurrencyMismatchException::class);
});

it('formats money per D09 9.21 rules', function (): void {
    expect(Money::fromDecimalString('8500.00')->format())->toBe('Rs 8,500')
        ->and(Money::fromDecimalString('8500.50')->format())->toBe('Rs 8,500.50')
        ->and(Money::fromDecimalString('-500.00')->format())->toBe('-Rs 500')
        ->and(Money::fromDecimalString('-500.00')->format(accountingNegative: true))->toBe('(Rs 500)')
        ->and(Money::fromDecimalString('850000.00')->format(southAsianGrouping: true))->toBe('Rs 8,50,000');
});

it('casts DECIMAL strings and Money objects in MoneyCast and rejects floats', function (): void {
    $cast = new MoneyCast;
    $model = new class extends Model {};

    $loaded = $cast->get($model, 'amount', '1250.50', ['currency' => 'PKR']);
    expect($loaded)->toBeInstanceOf(Money::class)
        ->and($loaded?->toDecimalString())->toBe('1250.50');

    expect($cast->set($model, 'amount', Money::fromDecimalString('99.95'), []))->toBe('99.95')
        ->and($cast->set($model, 'amount', '42.10', []))->toBe('42.10')
        ->and($cast->set($model, 'amount', null, []))->toBeNull()
        ->and(fn () => $cast->set($model, 'amount', 12.34, []))->toThrow(InvalidArgumentException::class);
});

it('exercises Currency helpers and zero-decimal money paths', function (): void {
    expect(Currency::fromCode('usd')->code)->toBe('USD')
        ->and(Currency::fromCode('GBP')->symbol)->toBe('£')
        ->and(Currency::fromCode('EUR')->displaySymbol())->toBe('€')
        ->and(Currency::fromCode('SAR')->code)->toBe('SAR')
        ->and(Currency::fromCode('AED')->code)->toBe('AED')
        ->and(Currency::fromCode('JPY')->code)->toBe('JPY')
        ->and(Currency::fromCode('JPY')->displaySymbol())->toBe('JPY')
        ->and((string) Currency::pkr())->toBe('PKR')
        ->and(Currency::pkr()->equals(Currency::fromCode('PKR')))->toBeTrue()
        ->and(Currency::pkr()->equals(Currency::fromCode('USD')))->toBeFalse();

    expect(fn () => new Currency('pk'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new Currency('PKR', 5))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new Currency('PKR', -1))->toThrow(InvalidArgumentException::class);

    $jpy = new Currency('JPY', 0, '¥');
    expect(Money::fromDecimalString('100', $jpy)->toDecimalString())->toBe('100')
        ->and(Money::fromDecimalString('100.4', $jpy)->toDecimalString())->toBe('100')
        ->and(Money::fromDecimalString('100.5', $jpy)->toDecimalString())->toBe('101')
        ->and(Money::of(250, $jpy)->amount)->toBe(250)
        ->and(Money::zero('USD')->currency->code)->toBe('USD');

    $pkr = Money::fromDecimalString('100.00');
    expect($pkr->greaterThan(Money::fromDecimalString('99.99')))->toBeTrue()
        ->and($pkr->greaterThanOrEqual(Money::fromDecimalString('100.00')))->toBeTrue()
        ->and($pkr->lessThan(Money::fromDecimalString('100.01')))->toBeTrue()
        ->and($pkr->lessThanOrEqual(Money::fromDecimalString('100.00')))->toBeTrue()
        ->and(Money::fromDecimalString('0')->format())->toBe('Rs 0');
});
