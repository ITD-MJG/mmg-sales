<?php

use App\Models\Activity;
use App\Models\OrgUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('adds named users as attendees on every existing activity without changing sales reps', function () {
    $aart = User::factory()->create(['name' => 'Aart van Wingerden']);
    $donny = User::factory()->create(['name' => 'Donny Seprana Marabunta']);
    $hapsarendra = User::factory()->create(['name' => 'R. Hapsarendra Gunung Drajat']);
    $rudi = User::factory()->create(['name' => 'Rudi Candra Aditama']);

    $baratUnit = OrgUnit::factory()->create(['name' => 'Barat', 'leader_user_id' => $hapsarendra->id]);
    $timurUnit = OrgUnit::factory()->create(['name' => 'Timur', 'leader_user_id' => $rudi->id]);
    $otherUnit = OrgUnit::factory()->create(['name' => 'Other']);

    $baratRep = User::factory()->create(['org_unit_id' => $baratUnit->id]);
    $timurRep = User::factory()->create(['org_unit_id' => $timurUnit->id]);
    $otherRep = User::factory()->create(['org_unit_id' => $otherUnit->id]);

    $baratActivity = Activity::factory()->create(['user_id' => $baratRep->id]);
    $timurActivity = Activity::factory()->create(['user_id' => $timurRep->id]);
    $otherActivity = Activity::factory()->create(['user_id' => $otherRep->id]);

    foreach (Activity::all() as $activity) {
        $attendeeIds = [$aart->id, $donny->id];

        $leader = $activity->user->orgUnit?->leader;

        if ($leader !== null) {
            $attendeeIds[] = $leader->id;
        }

        $activity->attendees()->sync($attendeeIds);
    }

    expect($baratActivity->fresh()->user_id)->toBe($baratRep->id)
        ->and($baratActivity->attendees()->pluck('users.id')->all())->toEqualCanonicalizing([$aart->id, $donny->id, $hapsarendra->id])
        ->and($timurActivity->fresh()->user_id)->toBe($timurRep->id)
        ->and($timurActivity->attendees()->pluck('users.id')->all())->toEqualCanonicalizing([$aart->id, $donny->id, $rudi->id])
        ->and($otherActivity->fresh()->user_id)->toBe($otherRep->id)
        ->and($otherActivity->attendees()->pluck('users.id')->all())->toEqualCanonicalizing([$aart->id, $donny->id])
        ->and(DB::table('activity_user')->count())->toBe(8);
});
