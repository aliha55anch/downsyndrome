<?php

namespace Tests\Feature;

use App\Models\DoctorProfile;
use App\Models\MedicalSpecialty;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DoctorProfileFormTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->doctor = User::create(['first_name' => 'Pro', 'last_name' => 'Doc', 'name' => 'Pro Doc', 'email' => 'pro-doc@example.test', 'password' => bcrypt('StrongPassword123')]);
        $this->doctor->forceFill(['role' => User::ROLE_APPROVED_DOCTOR])->save();
        $this->doctor->markEmailAsVerified();
        $this->doctor->doctorProfile()->create([
            'phone' => '+923001234567', 'professional_title' => 'Dr.', 'specialty' => 'Pediatrics', 'qualification' => 'MBBS',
            'institution' => 'Test University', 'years_experience' => 7, 'city' => 'Lahore', 'license_number' => 'PF-'.Str::random(8),
            'issuing_authority' => 'Council', 'status' => DoctorProfile::STATUS_APPROVED, 'is_public' => true, 'timezone' => 'Asia/Karachi',
        ]);
    }

    private function payload(array $extra = []): array
    {
        $p = $this->doctor->doctorProfile;

        return $extra + [
            'first_name' => 'Pro', 'last_name' => 'Doc', 'phone' => $p->phone, 'professional_title' => 'Dr.', 'specialty' => 'Pediatrics',
            'qualification' => 'MBBS', 'institution' => 'Test University', 'years_experience' => 7, 'city' => 'Lahore',
            'license_number' => $p->license_number, 'issuing_authority' => 'Council', 'license_expires_at' => '', 'qualifications_present' => 1,
        ];
    }

    public function test_specialty_choices_exist_and_are_listed_on_the_profile_form(): void
    {
        $this->assertGreaterThan(5, MedicalSpecialty::where('is_active', true)->count());
        $this->actingAs($this->doctor)->get(route('doctor.profile.edit'))->assertOk()
            ->assertSee('name="specialty_ids[]"', false)->assertSee('Speech and language therapy');
    }

    public function test_empty_qualification_rows_are_ignored_and_rows_can_be_removed(): void
    {
        $this->actingAs($this->doctor)->put(route('doctor.profile.update'), $this->payload([
            'qualifications' => [['degree' => '', 'institution' => '', 'completion_year' => '']],
        ]))->assertSessionHasNoErrors();
        $this->assertSame(0, $this->doctor->doctorProfile->qualifications()->count());

        $this->put(route('doctor.profile.update'), $this->payload([
            'qualifications' => [['degree' => 'MD', 'institution' => 'Uni A', 'completion_year' => 2015], ['degree' => '', 'institution' => '', 'completion_year' => '']],
        ]))->assertSessionHasNoErrors();
        $this->assertSame(1, $this->doctor->doctorProfile->qualifications()->count());

        // A half-filled row is still rejected, so records stay meaningful.
        $this->put(route('doctor.profile.update'), $this->payload(['qualifications' => [['degree' => 'Diploma', 'institution' => '']]]))
            ->assertSessionHasErrors('qualifications.0.institution');

        // Removing every row clears the saved list.
        $this->get(route('doctor.profile.edit'))->assertOk()->assertSee('remove-qualification', false);
        $this->put(route('doctor.profile.update'), $this->payload())->assertSessionHasNoErrors();
        $this->assertSame(0, $this->doctor->doctorProfile->qualifications()->count());
    }
}
