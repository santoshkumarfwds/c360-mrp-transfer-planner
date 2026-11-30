<?php

namespace Tests\Unit;

use App\Services\TransferValidator as V;
use PHPUnit\Framework\TestCase;

/**
 * Pure rule tests: no database. Numbers mirror the prototype's week-49 data.
 */
final class TransferValidatorTest extends TestCase
{
    /** P1: 12 masons Hartland II -> Elwood. Passes everything. */
    private function p1(): array
    {
        return [
            'source'    => ['name' => 'Sobha Hartland II', 'required' => 120, 'deployed' => 134],
            'target'    => ['name' => 'Sobha Elwood', 'required' => 85, 'deployed' => 71, 'inbound' => 0],
            'trade'     => 'Mason',
            'workers'   => array_map(static fn ($n) => ['code' => "W-{$n}", 'trade' => 'Mason'], range(10210, 10221)),
            'on_leave'  => [],
            'held'      => [],
            'km'        => 22,
            'threshold' => 40,
        ];
    }

    private function check(array $result, string $rule): array
    {
        foreach ($result['checks'] as $c) {
            if ($c['rule'] === $rule) {
                return $c;
            }
        }
        $this->fail("Rule {$rule} missing");
    }

    public function testCleanProposalIsApprovableWithSixChecks(): void
    {
        $r = V::evaluate($this->p1());

        $this->assertTrue($r['approvable']);
        $this->assertCount(6, $r['checks']);
        $this->assertSame('Sobha Hartland II keeps 122 of 120 required', $this->check($r, V::SOURCE_KEEPS_PLAN)['detail']);
        $this->assertSame('12 of 12 are masons', $this->check($r, V::TRADE_MATCH)['detail']);
    }

    /** P3: Sobha One 61 steel fixers vs 55 required; moving 12 leaves 49. */
    public function testSourceDroppingBelowPlanBlocks(): void
    {
        $f           = $this->p1();
        $f['source'] = ['name' => 'Sobha One', 'required' => 55, 'deployed' => 61];

        $r = V::evaluate($f);
        $c = $this->check($r, V::SOURCE_KEEPS_PLAN);

        $this->assertFalse($r['approvable']);
        $this->assertFalse($c['passed']);
        $this->assertSame('Sobha One would drop to 49 against 55 required (6 short)', $c['detail']);
    }

    public function testDestinationOverfillBlocks(): void
    {
        $f           = $this->p1();
        $f['target'] = ['name' => 'Sobha Elwood', 'required' => 85, 'deployed' => 80, 'inbound' => 0];

        $c = $this->check(V::evaluate($f), V::TARGET_NOT_OVERFILLED);

        $this->assertFalse($c['passed']);
        $this->assertSame('Sobha Elwood only needs 5; 12 requested', $c['detail']);
    }

    /** Fix over the prototype: workers already held for the destination count as filled. */
    public function testInboundWorkersCountTowardsDestination(): void
    {
        $f                      = $this->p1();
        $f['target']['inbound'] = 6; // 14 short, 6 already on the way -> needs 8

        $c = $this->check(V::evaluate($f), V::TARGET_NOT_OVERFILLED);

        $this->assertFalse($c['passed']);
        $this->assertSame('Sobha Elwood only needs 8 (6 already on the way); 12 requested', $c['detail']);
    }

    /** P6: one plumber among electricians. */
    public function testWrongTradeBlocks(): void
    {
        $f                         = $this->p1();
        $f['trade']                = 'Electrician';
        $f['workers']              = array_map(static fn ($n) => ['code' => "W-{$n}", 'trade' => 'Electrician'], range(14320, 14324));
        $f['workers'][4]['trade']  = 'Plumber';

        $r = V::evaluate($f);
        $c = $this->check($r, V::TRADE_MATCH);

        $this->assertFalse($r['approvable']);
        $this->assertSame('W-14324 is a Plumber', $c['detail']);
    }

    /** P5: W-20417 on approved leave. */
    public function testWorkerOnLeaveBlocks(): void
    {
        $f             = $this->p1();
        $f['on_leave'] = ['W-20417'];

        $c = $this->check(V::evaluate($f), V::WORKER_AVAILABLE);

        $this->assertFalse($c['passed']);
        $this->assertSame('W-20417 on approved leave', $c['detail']);
    }

    public function testWorkerInOpenTransferBlocks(): void
    {
        $f         = $this->p1();
        $f['held'] = ['W-10210' => 'TR-2026-0042', 'W-10211' => 'TR-2026-0042'];

        $c = $this->check(V::evaluate($f), V::NOT_IN_OPEN_TRANSFER);

        $this->assertFalse($c['passed']);
        $this->assertSame('2 already in TR-2026-0042', $c['detail']);
    }

    /** P4: Siniya -> Seahaven is 58 km. Warns but stays approvable. */
    public function testLongDistanceWarnsButDoesNotBlock(): void
    {
        $f       = $this->p1();
        $f['km'] = 58;

        $r = V::evaluate($f);
        $c = $this->check($r, V::DISTANCE_GUIDELINE);

        $this->assertTrue($r['approvable']);
        $this->assertTrue($c['passed']);
        $this->assertTrue($c['warn']);
        $this->assertSame('58 km, needs a transport arrangement', $c['detail']);
    }

    public function testThresholdIsConfigurable(): void
    {
        $f              = $this->p1();
        $f['threshold'] = 20;

        $c = $this->check(V::evaluate($f), V::DISTANCE_GUIDELINE);

        $this->assertTrue($c['warn']);
        $this->assertSame('Travel distance within 20 km', $c['label']);
    }
}
