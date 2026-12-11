<?php

namespace Tests\Feature;

use App\Controllers\Merchant\MenuController;
use App\Exceptions\AppError;
use App\Services\InventoryService;
use CodeIgniter\HTTP\Files\UploadedFile;
use Tests\Support\ApiTestCase;

class MenuInventoryTest extends ApiTestCase
{
    private function makeTestUpload(string $content, string $originalName, string $clientMime): UploadedFile
    {
        $tmp = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'test_' . bin2hex(random_bytes(8)) . '.tmp';
        file_put_contents($tmp, $content);

        return new class ($tmp, $originalName, $clientMime, strlen($content), UPLOAD_ERR_OK) extends UploadedFile {
            public function isValid(): bool
            {
                return $this->getError() === UPLOAD_ERR_OK;
            }

            public function move(string $targetPath, ?string $name = null, bool $overwrite = false): bool
            {
                $dest = rtrim($targetPath, '/\\') . DIRECTORY_SEPARATOR . ($name ?? $this->getName());
                copy($this->path, $dest);
                $this->hasMoved = true;
                return true;
            }
        };
    }

    public function testAc09MenuCrudPhotoValidationAndArchive(): void
    {
        $cat  = $this->db->table('menu_categories')->where('slug', 'makanan')->get()->getRowArray();
        $ctrl = new MenuController();

        // 1. Valid JPEG upload -> random filename in uploads/menus/
        $jpgBytes = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=');
        $validUp  = $this->makeTestUpload($jpgBytes, 'foto-menu.jpg', 'image/jpeg');
        $saved    = $ctrl->storeUploadedPhoto($validUp);
        $this->assertMatchesRegularExpression('#^uploads/menus/[a-f0-9]{32}\.jpg$#', $saved);
        $this->assertFileExists(FCPATH . $saved);
        @unlink(FCPATH . $saved);
        @unlink($validUp->getTempName());

        // 2. Reject .php file
        $phpUp = $this->makeTestUpload('<?php echo "pwned"; ?>', 'shell.php', 'application/x-php');
        try {
            $ctrl->storeUploadedPhoto($phpUp);
            $this->fail('Expected .php upload to be rejected');
        } catch (AppError $e) {
            $this->assertSame(422, $e->getCode());
        } finally {
            @unlink($phpUp->getTempName());
        }

        // 3. Reject PHP code disguised as .jpg
        $fakeJpg = $this->makeTestUpload('<?php echo "not an image"; ?>', 'evil.jpg', 'image/jpeg');
        try {
            $ctrl->storeUploadedPhoto($fakeJpg);
            $this->fail('Expected PHP-as-JPG upload to be rejected');
        } catch (AppError $e) {
            $this->assertSame(422, $e->getCode());
        } finally {
            @unlink($fakeJpg->getTempName());
        }

        // Create menu
        $res = $this->postAs('merchant1@foodorder.test', '/merchant/menus', [
            'category_id'         => $cat['id'],
            'name'                => 'Mie Ayam Bakso',
            'price'               => '18000',
            'prep_minutes'        => 12,
            'default_daily_stock' => 15,
        ]);
        $res->assertStatus(201);
        $menu = json_decode($res->getJSON(), true);
        $this->assertSame('18000.00', $menu['price']);

        // Update price
        $upd = $this->putAs('merchant1@foodorder.test', '/merchant/menus/' . $menu['id'], [
            'price' => '20000',
        ]);
        $upd->assertStatus(200);
        $upd->assertJSONFragment(['price' => '20000.00']);

        // Archive menu (soft delete via archived_at)
        $arch = $this->postAs('merchant1@foodorder.test', '/merchant/menus/' . $menu['id'] . '/archive');
        $arch->assertStatus(200);
        $row = $this->db->table('menus')->where('id', $menu['id'])->get()->getRowArray();
        $this->assertNotNull($row['archived_at']);
        $this->assertSame(0, (int) $row['is_active']);
    }

    public function testAc10InventoryEnsureDayIdempotentAndAdjustRules(): void
    {
        $m1     = $this->db->table('merchants')->where('slug', 'warung-nusantara')->get()->getRowArray();
        $m1Menu = $this->db->table('menus')->where('merchant_id', $m1['id'])->get()->getRowArray();
        $today  = now_wib()->toDateString();

        // Calling ensureDay twice creates exactly one row per menu
        $inv = new InventoryService();
        $inv->ensureDay((int) $m1['id'], $today);
        $inv->ensureDay((int) $m1['id'], $today);

        $count = $this->db->table('menu_inventory_daily')
            ->where('menu_id', $m1Menu['id'])
            ->where('stock_date', $today)
            ->countAllResults();
        $this->assertSame(1, $count);

        // Simulate 5 portions already reserved/sold
        $this->db->table('menu_inventory_daily')
            ->where('menu_id', $m1Menu['id'])
            ->where('stock_date', $today)
            ->update(['reserved_qty' => 3, 'sold_qty' => 2]);

        // Adjusting below 5 must be rejected
        $bad = $this->putAs('staff1@foodorder.test', '/merchant/inventory/' . $m1Menu['id'], [
            'daily_stock' => 4,
        ]);
        $bad->assertStatus(422);
        $bad->assertJSONFragment(['message' => 'Stok tidak boleh di bawah porsi yang sudah dipakai']);

        // Adjusting to 5 succeeds and remaining_qty becomes 0 (sold out)
        $ok = $this->putAs('staff1@foodorder.test', '/merchant/inventory/' . $m1Menu['id'], [
            'daily_stock' => 5,
        ]);
        $ok->assertStatus(200);
        $ok->assertJSONFragment(['daily_stock' => '5', 'remaining_qty' => 0, 'is_sold_out' => true]);

        // Reset used to 0 and set stock to 0 -> sold out
        $this->db->table('menu_inventory_daily')
            ->where('menu_id', $m1Menu['id'])
            ->where('stock_date', $today)
            ->update(['reserved_qty' => 0, 'sold_qty' => 0]);

        $zero = $this->putAs('merchant1@foodorder.test', '/merchant/inventory/' . $m1Menu['id'], [
            'daily_stock' => 0,
        ]);
        $zero->assertStatus(200);
        $zero->assertJSONFragment(['remaining_qty' => 0, 'is_sold_out' => true]);
    }
}
