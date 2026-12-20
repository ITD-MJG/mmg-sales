<?php

namespace Tests\Feature;

use App\Filament\Resources\Activities\Pages\CreateActivity;
use App\Filament\Resources\Activities\Pages\EditActivity;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\seed;
use function Pest\Livewire\livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    seed(RolesAndPermissionsSeeder::class);
});

it('can create a basic activity', function () {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    actingAs($user);

    $customer = Customer::factory()->create(['type' => 'hospital_clinic']);
    $contact = Contact::factory()->create(['customer_id' => $customer->id]);
    $lead = Lead::factory()->create([
        'customer_id' => $customer->id,
    ]);

    livewire(CreateActivity::class)
        ->set('data.lead_id', $lead->id)
        ->set('data.customer_id', $customer->id)
        ->set('data.type', 'Call')
        ->set('data.subject', 'Basic Call')
        ->set('data.performed_at', now()->format('Y-m-d H:i:s'))
        ->set('data.user_id', $user->id)
        ->call('create')
        ->assertHasNoFormErrors();

    assertDatabaseHas('activities', [
        'type' => 'Call',
        'subject' => 'Basic Call',
    ]);
});

it('can create an activity with a contact', function () {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    actingAs($user);

    $customer = Customer::factory()->create(['type' => 'hospital_clinic']);
    $contact = Contact::factory()->create(['customer_id' => $customer->id]);
    $lead = Lead::factory()->create([
        'customer_id' => $customer->id,
    ]);

    livewire(CreateActivity::class)
        ->set('data.lead_id', $lead->id)
        ->set('data.customer_id', $customer->id)
        ->set('data.contact_id', $contact->id)
        ->set('data.type', 'Call')
        ->set('data.subject', 'Call with Contact')
        ->set('data.performed_at', now()->format('Y-m-d H:i:s'))
        ->set('data.user_id', $user->id)
        ->call('create')
        ->assertHasNoFormErrors();

    assertDatabaseHas('activities', [
        'type' => 'Call',
        'customer_id' => $customer->id,
        'contact_id' => $contact->id,
    ]);
});

it('can create activity with date within 3 days backdate', function () {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    actingAs($user);

    $customer = Customer::factory()->create(['type' => 'hospital_clinic']);
    $contact = Contact::factory()->create(['customer_id' => $customer->id]);
    $lead = Lead::factory()->create([
        'customer_id' => $customer->id,
    ]);

    $dateWithin3Days = now()->subDays(2)->format('Y-m-d H:i:s');

    livewire(CreateActivity::class)
        ->set('data.lead_id', $lead->id)
        ->set('data.customer_id', $customer->id)
        ->set('data.type', 'Call')
        ->set('data.subject', 'Backdate Test')
        ->set('data.performed_at', $dateWithin3Days)
        ->set('data.user_id', $user->id)
        ->call('create')
        ->assertHasNoFormErrors();

    assertDatabaseHas('activities', [
        'type' => 'Call',
        'subject' => 'Backdate Test',
    ]);
});

it('can create activity with date older than 3 days', function () {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    actingAs($user);

    $customer = Customer::factory()->create(['type' => 'hospital_clinic']);
    $contact = Contact::factory()->create(['customer_id' => $customer->id]);
    $lead = Lead::factory()->create([
        'customer_id' => $customer->id,
    ]);

    $dateOlderThan3Days = now()->subDays(4)->format('Y-m-d H:i:s');

    livewire(CreateActivity::class)
        ->set('data.lead_id', $lead->id)
        ->set('data.customer_id', $customer->id)
        ->set('data.type', 'Call')
        ->set('data.subject', 'Old Activity')
        ->set('data.performed_at', $dateOlderThan3Days)
        ->set('data.user_id', $user->id)
        ->call('create')
        ->assertHasNoFormErrors();

    assertDatabaseHas('activities', [
        'type' => 'Call',
        'subject' => 'Old Activity',
    ]);
});

it('allows editing an old activity without changing its date', function () {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    actingAs($user);

    $customer = Customer::factory()->create(['type' => 'hospital_clinic']);
    $lead = Lead::factory()->create(['customer_id' => $customer->id]);
    $activity = Activity::factory()->create([
        'customer_id' => $customer->id,
        'lead_id' => $lead->id,
        'user_id' => $user->id,
        'type' => 'Call',
        'performed_at' => now()->subDays(10),
    ]);

    livewire(EditActivity::class, ['record' => $activity->id])
        ->set('data.subject', 'Updated Old Activity')
        ->call('save')
        ->assertHasNoFormErrors();

    assertDatabaseHas('activities', [
        'id' => $activity->id,
        'subject' => 'Updated Old Activity',
    ]);
});

it('can create activity for today', function () {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    actingAs($user);

    $customer = Customer::factory()->create(['type' => 'hospital_clinic']);
    $contact = Contact::factory()->create(['customer_id' => $customer->id]);
    $lead = Lead::factory()->create([
        'customer_id' => $customer->id,
    ]);

    $today = now()->format('Y-m-d H:i:s');

    livewire(CreateActivity::class)
        ->set('data.lead_id', $lead->id)
        ->set('data.customer_id', $customer->id)
        ->set('data.type', 'Call')
        ->set('data.subject', 'Today Activity')
        ->set('data.performed_at', $today)
        ->set('data.user_id', $user->id)
        ->call('create')
        ->assertHasNoFormErrors();

    assertDatabaseHas('activities', [
        'type' => 'Call',
        'subject' => 'Today Activity',
    ]);
});

it('can create activity for future date', function () {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    actingAs($user);

    $customer = Customer::factory()->create(['type' => 'hospital_clinic']);
    $contact = Contact::factory()->create(['customer_id' => $customer->id]);
    $lead = Lead::factory()->create([
        'customer_id' => $customer->id,
    ]);

    $futureDate = now()->addDays(2)->format('Y-m-d H:i:s');

    livewire(CreateActivity::class)
        ->set('data.lead_id', $lead->id)
        ->set('data.customer_id', $customer->id)
        ->set('data.type', 'Call')
        ->set('data.subject', 'Future Activity')
        ->set('data.performed_at', $futureDate)
        ->set('data.user_id', $user->id)
        ->call('create')
        ->assertHasNoFormErrors();

    assertDatabaseHas('activities', [
        'type' => 'Call',
        'subject' => 'Future Activity',
    ]);
});
it('can create activity without a lead', function () {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    actingAs($user);

    $customer = Customer::factory()->create(['type' => 'hospital_clinic']);

    livewire(CreateActivity::class)
        ->set('data.customer_id', $customer->id)
        ->set('data.type', 'Call')
        ->set('data.subject', 'Activity Without Lead')
        ->set('data.performed_at', now()->format('Y-m-d H:i:s'))
        ->set('data.user_id', $user->id)
        ->call('create')
        ->assertHasNoFormErrors();

    assertDatabaseHas('activities', [
        'type' => 'Call',
        'subject' => 'Activity Without Lead',
        'customer_id' => $customer->id,
        'lead_id' => null,
    ]);
});

it('can create activity then link to existing lead', function () {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    actingAs($user);

    $customer = Customer::factory()->create(['type' => 'hospital_clinic']);
    $lead = Lead::factory()->create([
        'customer_id' => $customer->id,
    ]);

    // Create activity without lead
    $activity = Activity::factory()->create([
        'customer_id' => $customer->id,
        'user_id' => $user->id,
        'lead_id' => null,
        'type' => 'Call',
        'performed_at' => now(),
    ]);

    // Edit activity to add lead
    livewire(EditActivity::class, ['record' => $activity->id])
        ->set('data.lead_id', $lead->id)
        ->call('save')
        ->assertHasNoFormErrors();

    assertDatabaseHas('activities', [
        'id' => $activity->id,
        'lead_id' => $lead->id,
    ]);
});

it('shows a modal warning when the selected lead has no estimated revenue', function () {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    actingAs($user);

    $customer = Customer::factory()->create(['type' => 'hospital_clinic']);
    $lead = Lead::factory()->create([
        'customer_id' => $customer->id,
        'estimated_revenue' => null,
        'expected_closing_date' => null,
    ]);

    livewire(CreateActivity::class)
        ->set('data.lead_id', $lead->id)
        ->assertDispatched('open-modal')
        ->assertSee('incomplete-lead-warning')
        ->assertDontSee('fi-modal-close-btn', escape: false);
});

it('does not warn when the selected lead has estimated revenue and closing date', function () {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    actingAs($user);

    $customer = Customer::factory()->create(['type' => 'hospital_clinic']);
    $lead = Lead::factory()->create([
        'customer_id' => $customer->id,
        'estimated_revenue' => 15000000,
        'expected_closing_date' => now()->addMonth(),
    ]);

    livewire(CreateActivity::class)
        ->set('data.lead_id', $lead->id)
        ->assertNotDispatched('open-modal')
        ->assertDontSee('incomplete-lead-warning');
});
