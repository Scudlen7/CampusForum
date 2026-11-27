<?php

namespace Tests\Feature;

use App\Models\StudentCertification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class CertificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_submit_certification(): void
    {
        Storage::fake('local');
        $this->seed();

        $user = User::where('username', 'demo_student')->first();
        $this->actingAs($user);

        $response = $this->post('/user/certification', [
            'student_no' => '2022001001',
            'image' => UploadedFile::fake()->image('student-card.jpg'),
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertOk()->assertJson(['message' => '认证申请已提交']);
        $this->assertDatabaseHas('student_certifications', [
            'user_id' => $user->id,
            'student_no' => '2022001001',
            'status' => 0,
        ]);
    }

    public function test_user_cannot_resubmit_while_pending(): void
    {
        Storage::fake('local');
        $this->seed();

        $user = User::where('username', 'demo_student')->first();
        $this->actingAs($user);

        $this->post('/user/certification', [
            'student_no' => '2022001001',
            'image' => UploadedFile::fake()->image('student-card.jpg'),
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ])->assertOk();

        $this->post('/user/certification', [
            'student_no' => '2022001002',
            'image' => UploadedFile::fake()->image('student-card-2.jpg'),
        ], [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ])
            ->assertStatus(422)
            ->assertJson(['message' => '认证申请审核中，请耐心等待']);
    }

    public function test_rejected_application_keeps_its_material_until_replacement_is_saved(): void
    {
        $user = User::factory()->create();
        $disk = Storage::fake('local');
        $disk->put('certs/original.jpg', 'original material');
        $application = $user->certification()->create([
            'student_no' => '2026001',
            'image_path' => 'certs/original.jpg',
            'status' => StudentCertification::STATUS_REJECTED,
            'reject_reason' => '<请重新上传清晰照片>',
        ]);
        $failedDisk = Mockery::mock();
        $failedDisk->shouldReceive('put')->once()->andReturn(false);
        Storage::shouldReceive('disk')->with('local')->once()->andReturn($failedDisk);

        $this->actingAs($user)->postJson('/user/certification', [
            'student_no' => '2026002',
            'image' => UploadedFile::fake()->image('replacement.jpg'),
        ])->assertServiceUnavailable();
        $this->assertSame('certs/original.jpg', $application->fresh()->image_path);
        $this->assertSame('original material', $disk->get('certs/original.jpg'));

        Storage::shouldReceive('disk')->with('local')->andReturn($disk);
        $this->postJson('/user/certification', [
            'student_no' => '2026002',
            'image' => UploadedFile::fake()->image('replacement.jpg'),
        ])->assertOk();
        $application->refresh();
        $this->assertSame(StudentCertification::STATUS_PENDING, $application->status);
        $this->assertSame(1, $application->revision);
        $this->assertNull($application->reject_reason);
        $disk->assertExists($application->image_path)->assertMissing('certs/original.jpg');

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $url = '/admin/api/certifications/'.$application->id.'/approve';
        $this->flushSession()->actingAs($admin)->postJson($url, ['revision' => 0])->assertConflict();
        $this->postJson($url, ['revision' => 1])->assertOk();
    }
}
