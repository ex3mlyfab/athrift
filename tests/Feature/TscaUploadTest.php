<?php

namespace Tests\Feature;

use App\Models\SavingsPlan;
use App\Models\TscaUpload;
use App\Models\User;
use Database\Seeders\AccountMappingSeeder;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class TscaUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_upload_and_process_tsca_file()
    {
        $this->seed(RbacSeeder::class);
        $this->seed([
            ChartOfAccountsSeeder::class,
            AccountMappingSeeder::class,
        ]);
        $admin = User::where('email', 'admin@athrift.local')->first();
        if (! $admin) {
            $admin = User::factory()->create(['type' => 'admin']);
        }

        SavingsPlan::create([
            'name' => 'Default Plan',
            'type' => 'regular',
            'is_default' => true,
        ]);

        $file = UploadedFile::fake()->createWithContent(
            'tsca.csv',
            "ippis_no,name,amount\n12345,John Doe,5000\n67890,Jane Smith,7000"
        );

        $response = $this->actingAs($admin, 'admin')->post(route('admin.uploads.tsca.store'), [
            'month' => 'January',
            'year' => 2026,
            'file' => $file,
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('tsca_uploads', [
            'month' => 'January',
            'year' => 2026,
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('tsca_upload_rows', [
            'ippis_no' => '12345',
            'name' => 'John Doe',
            'amount' => 5000,
        ]);

        $upload = TscaUpload::first();

        $this->actingAs($admin, 'admin')->post(route('admin.uploads.tsca.approve', $upload->id));

        $this->assertDatabaseHas('tsca_uploads', [
            'id' => $upload->id,
            'status' => 'completed',
        ]);

        $this->assertDatabaseHas('users', [
            'ippis_no' => '12345',
            'first_name' => 'John',
            'last_name' => 'Doe',
        ]);

        $this->assertDatabaseHas('savings_contributions', [
            'amount' => 5000,
            'type' => 'deposit',
        ]);
    }
}
