<?php

namespace Tests\Feature;

use App\Filament\Resources\Activities\ActivityResource;
use App\Filament\Resources\Activities\Pages\CreateActivity;
use App\Filament\Resources\Activities\Pages\ViewActivity;
use App\Filament\Resources\Activities\RelationManagers\EmailsRelationManager;
use App\Mail\ActivityEmailMail;
use App\Models\Activity;
use App\Models\ActivityEmail;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\seed;
use function Pest\Livewire\livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    seed(RolesAndPermissionsSeeder::class);
    $this->user = User::factory()->create();
    $this->user->assignRole('Super Admin');
    actingAs($this->user);
});

function emailActivityData(User $user, string $type = 'Email'): array
{
    $customer = Customer::factory()->create(['type' => 'hospital_clinic']);
    $lead = Lead::factory()->create(['customer_id' => $customer->id]);

    return [
        'lead_id' => $lead->id,
        'customer_id' => $customer->id,
        'type' => $type,
        'subject' => 'Follow up',
        'performed_at' => now()->format('Y-m-d H:i:s'),
        'user_id' => $user->id,
    ];
}

it('sends the composed email and saves it to the activity history', function () {
    Mail::fake();

    livewire(CreateActivity::class)
        ->fillForm([
            ...emailActivityData($this->user),
            'email' => [
                'to' => 'buyer@example.com',
                'cc' => 'boss@example.com',
                'subject' => 'Quotation',
                'body' => '<p>Please find our quote.</p>',
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $activity = Activity::firstWhere('subject', 'Follow up');
    $saved = $activity->emails()->sole();

    expect($saved)
        ->to->toBe('buyer@example.com')
        ->cc->toBe('boss@example.com')
        ->subject->toBe('Quotation')
        ->body->toBe('<p>Please find our quote.</p>')
        ->user_id->toBe($this->user->id);

    Mail::assertSent(ActivityEmailMail::class, fn ($mail) => $mail->hasTo('buyer@example.com') && $mail->hasCc('boss@example.com'));
});

it('requires the compose fields only for the Email type', function () {
    Mail::fake();

    livewire(CreateActivity::class)
        ->fillForm(emailActivityData($this->user))
        ->call('create')
        ->assertHasFormErrors(['email.to', 'email.subject', 'email.body']);

    livewire(CreateActivity::class)
        ->fillForm(emailActivityData($this->user, 'Call'))
        ->call('create')
        ->assertHasNoFormErrors();

    Mail::assertNothingSent();
    assertDatabaseCount('activity_emails', 0);
});

it('keeps the activity but records no history when sending fails', function () {
    Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp down'));

    livewire(CreateActivity::class)
        ->fillForm([
            ...emailActivityData($this->user),
            'email' => ['to' => 'buyer@example.com', 'subject' => 'Quotation', 'body' => '<p>Hi</p>'],
        ])
        ->call('create')
        ->assertNotified('Activity saved, but the email could not be sent');

    expect(Activity::where('subject', 'Follow up')->exists())->toBeTrue();
    assertDatabaseCount('activity_emails', 0);
});

it('lists sent emails on the view page and previews the body', function () {
    $activity = Activity::factory()->create(['type' => 'Email']);
    $email = ActivityEmail::factory()->for($activity)->create([
        'subject' => 'Quotation',
        'body' => '<p>Please find our quote.</p>',
    ]);

    $this->get(ActivityResource::getUrl('view', ['record' => $activity]))->assertSuccessful();

    $modal = livewire(EmailsRelationManager::class, ['ownerRecord' => $activity, 'pageClass' => ViewActivity::class])
        ->assertCanSeeTableRecords([$email])
        ->mountTableAction('view', $email)
        ->getMountedActionModalHtml();

    expect($modal)->toContain('Please find our quote.')->toContain('Quotation');
});
