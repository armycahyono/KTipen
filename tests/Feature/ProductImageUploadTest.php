<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductImageUploadTest extends TestCase
{
    use DatabaseTransactions;

    public function test_can_create_product_with_image_and_upload_replace_image(): void
    {
        Storage::fake('public');

        $owner = User::where('role', 'owner')->firstOrFail();
        Sanctum::actingAs($owner);

        // 1. Tambah produk baru disertai gambar
        $file1 = UploadedFile::fake()->image('beras.png', 300, 300);
        $createRes = $this->post('/api/v2/catalog/products', [
            'product_name' => 'Produk Tes Gambar',
            'product_category_id' => 1,
            'product_type' => 'goods',
            'base_unit_id' => 1,
            'selling_price' => 25000,
            'image' => $file1,
        ], ['Accept' => 'application/json']);

        $createRes->assertStatus(201)
            ->assertJsonPath('status', 'success');

        $productId = (int) $createRes->json('data.product.id');
        $imageUrl = (string) $createRes->json('data.product.image_url');
        $this->assertStringContainsString("/api/v2/catalog/products/{$productId}/image", $imageUrl);

        $media1 = DB::table('product_media')->where('product_id', $productId)->first();
        $this->assertNotNull($media1);
        Storage::disk('public')->assertExists($media1->file_path);

        // 2. Endpoint publik gambar mengembalikan 200
        $this->get("/api/v2/catalog/products/{$productId}/image")->assertStatus(200);

        // 3. Ganti gambar pada produk yang sudah ada
        $file2 = UploadedFile::fake()->image('beras-baru.jpg', 400, 400);
        $uploadRes = $this->post("/api/v2/catalog/products/{$productId}/image", [
            'image' => $file2,
        ], ['Accept' => 'application/json']);

        $uploadRes->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $media2 = DB::table('product_media')->where('product_id', $productId)->first();
        $this->assertNotNull($media2);
        Storage::disk('public')->assertExists($media2->file_path);
        Storage::disk('public')->assertMissing($media1->file_path);
    }
}
