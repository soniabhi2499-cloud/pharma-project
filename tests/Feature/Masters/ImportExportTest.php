<?php

namespace Tests\Feature\Masters;

use App\Models\Customer;
use App\Models\Doctor;
use App\Models\Product;
use App\Models\Territory;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ImportExportTest extends TestCase
{
    private const PRODUCT_HEAD = ['code', 'name', 'composition', 'category', 'pack_size', 'unit', 'hsn_code', 'mrp', 'stockist_rate', 'retailer_rate', 'gst_rate', 'scheme', 'active'];

    public function test_products_import_creates_then_updates_by_code(): void
    {
        $rep = $this->executive();

        $this->actingAs($rep)->post('/import/products', ['file' => $this->csv([
            self::PRODUCT_HEAD,
            ['amx500', 'Amoxil 500', 'Amoxicillin', 'Capsule', '10x10', 'Strip', '3004', '120', '82.5', '96', '5%', '10+1', 'Yes'],
            ['', 'Paracip 650', 'Paracetamol', 'Tablet', '15', 'Strip', '', '35', '22', '28', '12', '', ''],
        ])])->assertRedirect('/products')->assertSessionHas('success', 'Products imported: 2 added, 0 updated.');

        $this->assertSame(['AMX500', 'PR-0001'], Product::orderBy('id')->pluck('code')->all());

        // Same code updates; blank cells keep the current values.
        $this->actingAs($rep)->post('/import/products', ['file' => $this->csv([
            self::PRODUCT_HEAD,
            ['AMX500', '', '', '', '', '', '', '125', '', '', '', '', 'No'],
        ])])->assertSessionHas('success', 'Products imported: 0 added, 1 updated.');

        $product = Product::where('code', 'AMX500')->first();
        $this->assertSame('125.00', $product->mrp);
        $this->assertSame('Amoxil 500', $product->name);
        $this->assertSame('82.50', $product->stockist_rate);
        $this->assertFalse($product->is_active);
    }

    public function test_one_bad_row_imports_nothing(): void
    {
        $rep = $this->executive();

        $this->actingAs($rep)->from('/import/products')->post('/import/products', ['file' => $this->csv([
            self::PRODUCT_HEAD,
            ['OK1', 'Good', '', '', '', 'Strip', '', '100', '70', '80', '5', '', ''],
            ['BAD1', 'Bad', '', '', '', 'Strip', '', '100', '170', '80', '7', '', ''],
            ['OK1', 'Duplicate', '', '', '', 'Strip', '', '100', '70', '80', '5', '', ''],
        ])])->assertRedirect('/import/products')->assertSessionHas('importErrors', function (array $errors) {
            return str_contains(implode(' ', $errors), 'Row 3: Stockist rate cannot be more than MRP.')
                && str_contains(implode(' ', $errors), 'Row 4: code OK1 also appears on row 2.');
        });

        $this->assertSame(0, Product::count());
    }

    public function test_missing_columns_are_reported(): void
    {
        $this->actingAs($this->executive())->post('/import/products', ['file' => $this->csv([['name'], ['Only name']])])
            ->assertSessionHas('importErrors', fn ($errors) => str_contains($errors[0], 'Missing column(s): unit, mrp'));
    }

    public function test_doctor_import_links_products_stockist_and_territory(): void
    {
        $rep = $this->executive();
        $ws = ['workspace_id' => $rep->workspace_id];
        Product::factory()->create($ws + ['code' => 'AMX500']);
        Customer::factory()->create($ws + ['code' => 'STK1']);

        $this->actingAs($rep)->post('/import/doctors', ['file' => $this->csv([
            ['code', 'name', 'territory', 'category', 'visiting_days', 'visit_time_from', 'visit_time_to', 'preferred_stockist_code', 'product_codes'],
            ['', 'Dr. Anita Sharma', 'Indore Central', 'a', 'Mon, thursday', '5 PM', '8:30 PM', 'stk1', 'amx500'],
        ])])->assertSessionHasNoErrors()->assertSessionHas('success');

        $doctor = Doctor::with('products', 'preferredStockist', 'territory')->firstOrFail();
        $this->assertSame('Indore Central', $doctor->territory->name);
        $this->assertSame(['mon', 'thu'], $doctor->visiting_days);
        $this->assertSame('17:00', substr($doctor->visit_time_from, 0, 5));
        $this->assertSame('20:30', substr($doctor->visit_time_to, 0, 5));
        $this->assertSame('STK1', $doctor->preferredStockist->code);
        $this->assertSame(['AMX500'], $doctor->products->pluck('code')->all());
        $this->assertSame($rep->workspace_id, Territory::first()->workspace_id);
    }

    public function test_import_cannot_reference_another_workspace(): void
    {
        $rep = $this->executive();
        Product::factory()->create(['code' => 'FOREIGN']);

        $this->actingAs($rep)->post('/import/doctors', ['file' => $this->csv([
            ['name', 'product_codes'],
            ['Dr. X', 'FOREIGN'],
        ])])->assertSessionHas('importErrors', fn ($errors) => str_contains($errors[0], 'Product code FOREIGN is not in Products.'));
    }

    public function test_customer_import_uses_default_credit_days(): void
    {
        $rep = $this->executive();
        $rep->workspace->update(['default_credit_days' => 21]);

        $this->actingAs($rep)->post('/import/customers', ['file' => $this->csv([
            ['type', 'firm_name', 'phone'],
            ['Chemist', 'City Chemists', '9876543210'],
        ])])->assertSessionHasNoErrors();

        $customer = Customer::firstOrFail();
        $this->assertSame(21, $customer->credit_days);
        $this->assertSame('chemist', $customer->type->value);
    }

    public function test_exported_xlsx_can_be_imported_back(): void
    {
        $rep = $this->executive();
        $ws = ['workspace_id' => $rep->workspace_id];
        $doctor = Doctor::factory()->create($ws + ['visiting_days' => ['mon', 'fri'], 'visit_time_from' => '10:00']);
        $doctor->products()->attach(Product::factory()->create($ws));

        $download = $this->actingAs($rep)->get('/doctors/export')->assertOk();
        $xlsx = file_get_contents($download->baseResponse->getFile()->getPathname());

        $this->actingAs($rep)->post('/import/doctors', ['file' => UploadedFile::fake()->createWithContent('doctors.xlsx', $xlsx)])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Doctors imported: 0 added, 1 updated.');

        $this->assertSame(1, Doctor::count());
        $this->assertSame(['mon', 'fri'], $doctor->fresh()->visiting_days);
        $this->assertCount(1, $doctor->fresh()->products);
    }

    public function test_template_and_export_download(): void
    {
        $rep = $this->executive();
        Doctor::factory()->create(['workspace_id' => $rep->workspace_id]);

        $this->actingAs($rep)->get('/import')->assertOk();
        $this->actingAs($rep)->get('/import/doctors')->assertOk()->assertSee('preferred_stockist_code');
        $this->actingAs($rep)->get('/import/doctors/template')->assertOk()->assertDownload('doctors-import-template.xlsx');
        $this->actingAs($rep)->get('/doctors/export?status=all')->assertOk()->assertDownload('doctors-'.now()->format('Y-m-d').'.xlsx');
        $this->actingAs($rep)->get('/customers/export')->assertOk();
        $this->actingAs($rep)->get('/products/export')->assertOk();
        $this->actingAs($rep)->get('/import/unknown')->assertNotFound();
    }
}
