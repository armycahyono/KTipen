# SALAMPOS 2.0 — TECHNICAL IMPLEMENTATION BLUEPRINT
# TAHAP 3.2 & 3.3: MODULAR PROVIDERS, CONTRACTS & TENANT CONTEXT ARCHITECTURE

**Proyek:** SalamPOS 2.0  
**Status:** DIKUNCI — BASELINE IMPLEMENTASI TEKNIS (TAHAP 3.2 & 3.3)  
**Lingkup:** Orkestrasi Modul Laravel, Interface Kontrak Lintas Domain & Mesin Isolasi Multi-Tenant  
**Prinsip Desain:** *Zero Hard Coupling, Inversion of Control (IoC), Leak-Proof Tenant Context, Scoped Resolvers.*

---

# BAGIAN 1: ORKESTRASI MODULE PROVIDER & KONTRAK (TAHAP 3.2)

## 1. Mekanisme Pemuatan Modul Otomatis (Modular Auto-Discovery)

Setiap modul mendaftarkan Service Provider masing-masing melalui satu pintu utama di `app/Core/Providers/ModularMonolithServiceProvider.php`.

```php
namespace App\Core\Providers;

use Illuminate\Support\ServiceProvider;

class ModularMonolithServiceProvider extends ServiceProvider
{
    /**
     * Daftar 11 Module Service Providers Resmi SalamPOS 2.0
     */
    protected array $moduleProviders = [
        \App\Modules\TenancyAndAccess\Providers\TenancyAndAccessServiceProvider::class,
        \App\Modules\SharedInfrastructure\Providers\SharedInfrastructureServiceProvider::class,
        \App\Modules\ProductCatalog\Providers\ProductCatalogServiceProvider::class,
        \App\Modules\CustomerCrm\Providers\CustomerCrmServiceProvider::class,
        \App\Modules\TaxAndCalculation\Providers\TaxAndCalculationServiceProvider::class,
        \App\Modules\InventoryAndCosting\Providers\InventoryAndCostingServiceProvider::class,
        \App\Modules\Procurement\Providers\ProcurementServiceProvider::class,
        \App\Modules\SalesAndPos\Providers\SalesAndPosServiceProvider::class,
        \App\Modules\OmnichannelStore\Providers\OmnichannelStoreServiceProvider::class,
        \App\Modules\FinanceAndAccounting\Providers\FinanceAndAccountingServiceProvider::class,
        \App\Modules\ReportingAndAnalytics\Providers\ReportingAndAnalyticsServiceProvider::class,
    ];

    public function register(): void
    {
        foreach ($this->moduleProviders as $provider) {
            $this->app->register($provider);
        }
    }
}
```

---

## 2. Definisi Kontrak Layanan Antarmodul (Core Contracts)

Modul tidak saling memanggil Model Eloquent secara langsung. Komunikasi sinkron wajib menggunakan Interface Publik yang terdaftar pada IoC Container Laravel:

### A. Kontrak Modul 4 (Inventory Service Interface)
```php
namespace App\Modules\InventoryAndCosting\Contracts;

use App\Modules\InventoryAndCosting\DTOs\StockCheckResultDTO;
use App\Modules\InventoryAndCosting\DTOs\StockDeductionDTO;
use App\Modules\InventoryAndCosting\DTOs\StockReservationDTO;

interface InventoryServiceInterface
{
    public function checkAvailability(int $warehouseId, int $variantId, float $qty): StockCheckResultDTO;
    
    public function deductStockForSale(StockDeductionDTO $dto): void;
    
    public function createReservation(StockReservationDTO $dto): int;
    
    public function releaseReservation(int $reservationId): void;
}
```

### B. Kontrak Modul 9 (Calculation Engine Pipeline Interface)
```php
namespace App\Modules\TaxAndCalculation\Contracts;

use App\Modules\TaxAndCalculation\DTOs\CalculationPayloadDTO;
use App\Modules\TaxAndCalculation\DTOs\CalculationResultDTO;

interface CalculationPipelineInterface
{
    public function calculate(CalculationPayloadDTO $payload): CalculationResultDTO;
}
```

### C. Kontrak Modul 2 (Pricing Engine Interface)
```php
namespace App\Modules\ProductCatalog\Contracts;

use App\Modules\ProductCatalog\DTOs\PriceResolutionDTO;

interface PricingEngineInterface
{
    public function resolvePrice(int $variantId, int $unitId, float $qty, ?int $branchId, ?int $customerId, ?int $channelId): PriceResolutionDTO;
}
```

---

# BAGIAN 2: ARSITEKTUR TENANT CONTEXT & ISOLASI DATA (TAHAP 3.3)

## 1. Siklus Resolusi TenantContext (Request Lifecycle)

Setiap request HTTP yang masuk ke API backend melalui pipeline identifikasi tenant yang sangat ketat:

```text
[Incoming HTTP Request]
          │
          ▼
[IdentifyTenant Middleware]
          │
          ├── 1. Periksa Subdomain URL: `{slug}.salampos.id`
          ├── 2. Fallback: Header `X-Tenant-ID` (dari POS PWA / Mobile)
          └── 3. Validasi ke tabel `tenants` (status == 'active')
          │
          ▼
[Bind ke TenantContext (Singleton)]
          │
          ▼
[EnforceBranchScope Middleware]
          │
          ├── Periksa Header `X-Branch-ID`
          └── Validasi apakah user memiliki akses ke cabang tersebut via `user_branch_access`
          │
          ▼
[Eksekusi Controller & Query DB (Otomatis Dilindungi TenantScope)]
```

---

## 2. Implementasi TenantContext Singleton

Objek penyimpan identitas tenant yang sedang aktif dalam satu siklus request PHP:

```php
namespace App\Core\Context;

use App\Modules\TenancyAndAccess\Models\Tenant;
use App\Modules\TenancyAndAccess\Models\Branch;
use App\Modules\TenancyAndAccess\Models\User;

class TenantContext
{
    private ?Tenant $tenant = null;
    private ?Branch $branch = null;
    private ?User $user = null;

    public function setTenant(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function getTenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): int
    {
        if (!$this->tenant) {
            throw new \RuntimeException("TenantContext belum diinisialisasi untuk request ini.");
        }
        return $this->tenant->id;
    }

    public function setBranch(?Branch $branch): void
    {
        $this->branch = $branch;
    }

    public function branchId(): ?int
    {
        return $this->branch?->id;
    }

    public function setUser(?User $user): void
    {
        $this->user = $user;
    }

    public function user(): ?User
    {
        return $this->user;
    }
}
```

---

## 3. Global Scope & Eloquent Trait `BelongsToTenant`

Seluruh Eloquent Model yang memiliki kolom `tenant_id` (197 dari 203 tabel) wajib menyematkan trait ini:

```php
namespace App\Core\Traits;

use App\Core\Context\TenantContext;
use App\Core\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        // 1. Terapkan Global Scope otomatis (Inject "WHERE tenant_id = ?")
        static::addGlobalScope(new TenantScope());

        // 2. Auto-fill tenant_id saat pembuatan data baru
        static::creating(function (Model $model) {
            $context = app(TenantContext::class);
            if (!$model->tenant_id && $context->getTenant()) {
                $model->tenant_id = $context->id();
            }
        });
    }

    public function tenant()
    {
        return $this->belongsTo(\App\Modules\TenancyAndAccess\Models\Tenant::class, 'tenant_id');
    }
}
```

### Implementasi `TenantScope`:
```php
namespace App\Core\Scopes;

use App\Core\Context\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);
        
        // Hanya inject filter jika context tenant aktif terdeteksi
        if ($context->getTenant()) {
            $builder->where($model->getTable() . '.tenant_id', '=', $context->id());
        }
    }
}
```

---

## 4. Isolasi Tenant pada Background Queue Worker

Background worker (Redis Queue) berjalan di luar siklus HTTP request biasa. Untuk mencegah *tenant leakage* saat worker memproses pekerjaan asinkron:
1. **Queue Job Payload:** Setiap Job wajib membawa `tenant_id` dan `branch_id` di dalam constructor DTO-nya.
2. **Job Middleware (`SetTenantContextInQueue`):**  
   Saat job diambil dari Redis oleh worker daemon, middleware job otomatis menginisialisasi `TenantContext` sebelum metode `handle()` dieksekusi:
   ```php
   namespace App\Core\Queue\Middleware;

   use App\Core\Context\TenantContext;
   use App\Modules\TenancyAndAccess\Models\Tenant;

   class SetTenantContextInQueue
   {
       public function handle($job, $next)
       {
           if (isset($job->tenantId)) {
               $tenant = Tenant::withoutGlobalScopes()->find($job->tenantId);
               app(TenantContext::class)->setTenant($tenant);
           }
           
           return $next($job);
       }
   }
   ```
3. **Pembersihan State:** Setelah job selesai atau gagal, context dibersihkan agar tidak menempel pada job tenant berikutnya di worker yang sama.
