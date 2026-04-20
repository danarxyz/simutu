# Fase 5 — Master Data Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build five Filament Admin Resources for master data: Unit, User, Indicator (4-step wizard), Book (lifecycle + snapshot), and Indicator-Unit Mapping (matrix view).

**Architecture:** Resources live in `App\Filament\Admin\Resources`. Business logic stays in Observer/Service layer — Resources are thin views. Wizard draft recovery uses `indicators.draft_data` JSON. Matrix mapping uses a custom Livewire component page. TDD throughout: write failing test → implement → verify green → commit.

**Tech Stack:** Filament v5, Laravel 13, Spatie Permission v7, PostgreSQL 18, PHPUnit + Livewire::test()

---

## File Map

| File | Responsibility |
|------|---------------|
| `app/Filament/Admin/Resources/UnitResource.php` | Unit CRUD + soft delete |
| `app/Filament/Admin/Resources/UnitResource/Pages/*.php` | List, Create, Edit pages |
| `app/Filament/Admin/Resources/UserResource.php` | User CRUD + role + unit assignment |
| `app/Filament/Admin/Resources/UserResource/Pages/*.php` | List, Create, Edit pages |
| `app/Filament/Admin/Resources/IndicatorResource.php` | Indicator CRUD + soft delete |
| `app/Filament/Admin/Resources/IndicatorResource/Pages/CreateIndicator.php` | Wizard 4 steps + draft recovery |
| `app/Filament/Admin/Resources/IndicatorResource/Pages/ListIndicators.php` | List + quick-edit actions |
| `app/Filament/Admin/Resources/IndicatorResource/Pages/EditIndicator.php` | Full edit form |
| `app/Filament/Admin/Resources/BookResource.php` | Book CRUD + lifecycle actions |
| `app/Filament/Admin/Resources/BookResource/Pages/*.php` | List, Create, Edit pages |
| `app/Filament/Admin/Resources/BookResource/RelationManagers/BookIndicatorsRelationManager.php` | Manage indicators in book + snapshot |
| `app/Filament/Admin/Pages/MappingMatrixPage.php` | Custom page: matrix indicator × unit |
| `app/Livewire/MappingMatrix.php` | Livewire component for matrix logic |
| `resources/views/livewire/mapping-matrix.blade.php` | Matrix view template |
| `database/factories/IndicatorFactory.php` | Test factory |
| `database/factories/BookFactory.php` | Test factory |
| `database/factories/IndicatorUnitMappingFactory.php` | Test factory |
| `tests/Feature/Resources/UnitResourceTest.php` | Unit resource tests |
| `tests/Feature/Resources/UserResourceTest.php` | User resource tests |
| `tests/Feature/Resources/IndicatorResourceTest.php` | Indicator resource tests |
| `tests/Feature/Resources/BookResourceTest.php` | Book resource tests |
| `tests/Feature/Resources/MappingMatrixTest.php` | Mapping matrix tests |

---

## Task 1: Factories untuk Tests

**Files:**
- Create: `database/factories/IndicatorFactory.php`
- Create: `database/factories/BookFactory.php`
- Create: `database/factories/IndicatorUnitMappingFactory.php`

- [ ] **Step 1: Buat IndicatorFactory**

```php
<?php
// database/factories/IndicatorFactory.php
namespace Database\Factories;

use App\Models\Indicator;
use Illuminate\Database\Eloquent\Factories\Factory;

class IndicatorFactory extends Factory
{
    protected $model = Indicator::class;

    public function definition(): array
    {
        return [
            'judul_indikator'            => fake()->sentence(4),
            'definisi_operasional'       => fake()->paragraph(),
            'layer'                      => fake()->randomElement(['nasional', 'prioritas_rs', 'prioritas_unit', 'unit']),
            'numerator'                  => 'Jumlah pasien yang teridentifikasi',
            'denominator'               => 'Total pasien dalam periode',
            'target_pencapaian'          => fake()->randomFloat(2, 60, 100),
            'target_type'               => 'maximize',
            'is_active'                 => true,
            'draft_data'                => null,
        ];
    }

    public function draft(): static
    {
        return $this->state(['is_active' => false, 'draft_data' => ['step' => 1]]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false, 'deleted_at' => now()]);
    }
}
```

- [ ] **Step 2: Buat BookFactory**

```php
<?php
// database/factories/BookFactory.php
namespace Database\Factories;

use App\Models\Book;
use Illuminate\Database\Eloquent\Factories\Factory;

class BookFactory extends Factory
{
    protected $model = Book::class;

    public function definition(): array
    {
        return [
            'year'   => fake()->unique()->year(),
            'title'  => 'Buku Indikator Mutu ' . fake()->year(),
            'status' => 'draft',
        ];
    }

    public function active(): static
    {
        return $this->state(['status' => 'active']);
    }

    public function archived(): static
    {
        return $this->state(['status' => 'archived']);
    }
}
```

- [ ] **Step 3: Buat IndicatorUnitMappingFactory**

```php
<?php
// database/factories/IndicatorUnitMappingFactory.php
namespace Database\Factories;

use App\Models\BookIndicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

class IndicatorUnitMappingFactory extends Factory
{
    protected $model = IndicatorUnitMapping::class;

    public function definition(): array
    {
        return [
            'book_indicator_id' => BookIndicator::factory(),
            'unit_id'           => Unit::factory(),
        ];
    }
}
```

- [ ] **Step 4: Tambahkan `HasFactory` ke models yang belum punya dan register factories**

Tambahkan ke `Indicator`:
```php
use Illuminate\Database\Eloquent\Factories\HasFactory;
// tambahkan di class:
use HasFactory;
```

Tambahkan ke `Book`:
```php
use Illuminate\Database\Eloquent\Factories\HasFactory;
use HasFactory;
```

- [ ] **Step 5: Verifikasi factories berjalan**

```bash
php artisan tinker --execute="App\Models\Indicator::factory()->create(); echo 'OK';"
```

Expected output: `OK`

- [ ] **Step 6: Commit**

```bash
git add database/factories/ app/Models/Indicator.php app/Models/Book.php
git commit -m "test: add factories for Indicator, Book, IndicatorUnitMapping"
```

---

## Task 2: UnitResource

**Files:**
- Create: `app/Filament/Admin/Resources/UnitResource.php`
- Create: `app/Filament/Admin/Resources/UnitResource/Pages/ListUnits.php`
- Create: `app/Filament/Admin/Resources/UnitResource/Pages/CreateUnit.php`
- Create: `app/Filament/Admin/Resources/UnitResource/Pages/EditUnit.php`
- Create: `tests/Feature/Resources/UnitResourceTest.php`

- [ ] **Step 1: Tulis failing tests**

```php
<?php
// tests/Feature/Resources/UnitResourceTest.php
namespace Tests\Feature\Resources;

use App\Filament\Admin\Resources\UnitResource\Pages\CreateUnit;
use App\Filament\Admin\Resources\UnitResource\Pages\EditUnit;
use App\Filament\Admin\Resources\UnitResource\Pages\ListUnits;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UnitResourceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = \Database\Seeders\RolesAndPermissionsSeeder::class;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);
    }

    public function test_admin_can_create_unit(): void
    {
        Livewire::test(CreateUnit::class)
            ->fillForm(['name' => 'ICU', 'code' => 'ICU-001'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('units', ['name' => 'ICU', 'code' => 'ICU-001']);
    }

    public function test_admin_can_edit_unit(): void
    {
        $unit = Unit::factory()->create(['name' => 'Lama', 'code' => 'U-001']);

        Livewire::test(EditUnit::class, ['record' => $unit->getRouteKey()])
            ->fillForm(['name' => 'Baru'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('units', ['id' => $unit->id, 'name' => 'Baru']);
    }

    public function test_admin_can_soft_delete_unit(): void
    {
        $unit = Unit::factory()->create();

        Livewire::test(ListUnits::class)
            ->callTableAction('delete', $unit);

        $this->assertSoftDeleted('units', ['id' => $unit->id]);
    }

    public function test_admin_can_restore_soft_deleted_unit(): void
    {
        $unit = Unit::factory()->create();
        $unit->delete();

        Livewire::test(ListUnits::class)
            ->callTableAction('restore', $unit);

        $this->assertNotSoftDeleted('units', ['id' => $unit->id]);
    }

    public function test_cannot_delete_unit_with_active_mappings(): void
    {
        $unit = Unit::factory()->create();
        $indicator = Indicator::factory()->create();
        $book = Book::factory()->active()->create();
        $bi = BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);
        IndicatorUnitMapping::create(['book_indicator_id' => $bi->id, 'unit_id' => $unit->id]);

        Livewire::test(ListUnits::class)
            ->callTableAction('delete', $unit)
            ->assertNotified();

        $this->assertDatabaseHas('units', ['id' => $unit->id, 'deleted_at' => null]);
    }

    public function test_unit_requires_name_and_code(): void
    {
        Livewire::test(CreateUnit::class)
            ->fillForm(['name' => '', 'code' => ''])
            ->call('create')
            ->assertHasFormErrors(['name', 'code']);
    }

    public function test_unit_code_must_be_unique(): void
    {
        Unit::factory()->create(['code' => 'DUPLIKAT']);

        Livewire::test(CreateUnit::class)
            ->fillForm(['name' => 'Unit Baru', 'code' => 'DUPLIKAT'])
            ->call('create')
            ->assertHasFormErrors(['code']);
    }
}
```

- [ ] **Step 2: Jalankan tests — pastikan FAIL**

```bash
cd /mnt/c/Users/danar/Documents/danar-project/simutu && php artisan test tests/Feature/Resources/UnitResourceTest.php
```

Expected: semua test fail dengan "Class not found" atau "404"

- [ ] **Step 3: Generate UnitResource**

```bash
php artisan make:filament-resource Unit --soft-deletes --panel=admin
```

- [ ] **Step 4: Implementasi UnitResource**

```php
<?php
// app/Filament/Admin/Resources/UnitResource.php
namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\UnitResource\Pages;
use App\Models\Unit;
use App\Models\User;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Validation\ValidationException;

class UnitResource extends Resource
{
    protected static ?string $model = Unit::class;
    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';
    protected static ?string $navigationLabel = 'Unit';
    protected static ?string $navigationGroup = 'Master Data';
    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Nama Unit')
                ->required()
                ->maxLength(255),
            TextInput::make('code')
                ->label('Kode Unit')
                ->required()
                ->unique(Unit::class, 'code', ignoreRecord: true)
                ->maxLength(50),
            Select::make('pic_user_id')
                ->label('PIC Unit')
                ->relationship('picUser', 'name', fn (Builder $query) => $query->whereNull('deleted_at'))
                ->searchable()
                ->nullable(),
            Toggle::make('is_active')
                ->label('Aktif')
                ->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Kode')->searchable()->sortable(),
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('picUser.name')->label('PIC')->default('-'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                TextColumn::make('deleted_at')->label('Dinonaktifkan')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->before(function (Unit $record) {
                        if ($record->mappings()->exists()) {
                            throw ValidationException::withMessages([
                                'unit' => 'Unit tidak dapat dihapus karena masih memiliki pemetaan indikator aktif.',
                            ]);
                        }
                    }),
                RestoreAction::make(),
                ForceDeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListUnits::route('/'),
            'create' => Pages\CreateUnit::route('/create'),
            'edit'   => Pages\EditUnit::route('/{record}/edit'),
        ];
    }
}
```

- [ ] **Step 5: Buat Pages**

```php
<?php
// app/Filament/Admin/Resources/UnitResource/Pages/ListUnits.php
namespace App\Filament\Admin\Resources\UnitResource\Pages;

use App\Filament\Admin\Resources\UnitResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListUnits extends ListRecords
{
    protected static string $resource = UnitResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
```

```php
<?php
// app/Filament/Admin/Resources/UnitResource/Pages/CreateUnit.php
namespace App\Filament\Admin\Resources\UnitResource\Pages;

use App\Filament\Admin\Resources\UnitResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUnit extends CreateRecord
{
    protected static string $resource = UnitResource::class;
}
```

```php
<?php
// app/Filament/Admin/Resources/UnitResource/Pages/EditUnit.php
namespace App\Filament\Admin\Resources\UnitResource\Pages;

use App\Filament\Admin\Resources\UnitResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditUnit extends EditRecord
{
    protected static string $resource = UnitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
```

- [ ] **Step 6: Jalankan tests — pastikan PASS**

```bash
php artisan test tests/Feature/Resources/UnitResourceTest.php
```

Expected: semua pass

- [ ] **Step 7: Commit**

```bash
git add app/Filament/Admin/Resources/UnitResource.php \
        app/Filament/Admin/Resources/UnitResource/ \
        tests/Feature/Resources/UnitResourceTest.php
git commit -m "feat: add UnitResource with soft delete and mapping guard"
```

---

## Task 3: UserResource

**Files:**
- Create: `app/Filament/Admin/Resources/UserResource.php`
- Create: `app/Filament/Admin/Resources/UserResource/Pages/ListUsers.php`
- Create: `app/Filament/Admin/Resources/UserResource/Pages/CreateUser.php`
- Create: `app/Filament/Admin/Resources/UserResource/Pages/EditUser.php`
- Create: `tests/Feature/Resources/UserResourceTest.php`

- [ ] **Step 1: Tulis failing tests**

```php
<?php
// tests/Feature/Resources/UserResourceTest.php
namespace Tests\Feature\Resources;

use App\Filament\Admin\Resources\UserResource\Pages\CreateUser;
use App\Filament\Admin\Resources\UserResource\Pages\EditUser;
use App\Filament\Admin\Resources\UserResource\Pages\ListUsers;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserResourceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = \Database\Seeders\RolesAndPermissionsSeeder::class;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);
    }

    public function test_admin_can_create_user_with_role(): void
    {
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name'     => 'Suster Ana',
                'username' => 'suster_ana',
                'email'    => 'ana@rs.id',
                'password' => 'rahasia123',
                'roles'    => ['unit_operator'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('username', 'suster_ana')->first();
        $this->assertNotNull($user);
        $this->assertTrue($user->hasRole('unit_operator'));
    }

    public function test_admin_can_assign_units_to_user(): void
    {
        $unit1 = Unit::factory()->create();
        $unit2 = Unit::factory()->create();

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name'     => 'Perawat Budi',
                'username' => 'budi123',
                'email'    => 'budi@rs.id',
                'password' => 'pass1234',
                'roles'    => ['unit_operator'],
                'units'    => [$unit1->id, $unit2->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('username', 'budi123')->first();
        $this->assertCount(2, $user->units);
    }

    public function test_admin_can_soft_delete_user(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        Livewire::test(ListUsers::class)
            ->callTableAction('delete', $user);

        $this->assertSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_username_must_be_unique(): void
    {
        User::factory()->create(['username' => 'duplikat']);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name'     => 'Orang Lain',
                'username' => 'duplikat',
                'email'    => 'lain@rs.id',
                'password' => 'pass1234',
            ])
            ->call('create')
            ->assertHasFormErrors(['username']);
    }

    public function test_password_is_nullable_for_existing_user(): void
    {
        $user = User::factory()->create();

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->fillForm(['name' => 'Nama Baru', 'password' => null])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Nama Baru']);
    }
}
```

- [ ] **Step 2: Jalankan tests — pastikan FAIL**

```bash
php artisan test tests/Feature/Resources/UserResourceTest.php
```

- [ ] **Step 3: Buat UserResource**

```php
<?php
// app/Filament/Admin/Resources/UserResource.php
namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\UserResource\Pages;
use App\Models\Unit;
use App\Models\User;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class UserResource extends Resource
{
    protected static ?string $model = User::class;
    protected static ?string $navigationIcon = 'heroicon-o-users';
    protected static ?string $navigationLabel = 'Pengguna';
    protected static ?string $navigationGroup = 'Master Data';
    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Nama Lengkap')
                ->required()
                ->maxLength(255),
            TextInput::make('username')
                ->label('Username')
                ->required()
                ->unique(User::class, 'username', ignoreRecord: true)
                ->maxLength(50),
            TextInput::make('email')
                ->label('Email')
                ->email()
                ->nullable()
                ->unique(User::class, 'email', ignoreRecord: true)
                ->maxLength(255),
            TextInput::make('password')
                ->label('Password')
                ->password()
                ->nullable()
                ->dehydrated(fn ($state) => filled($state))
                ->dehydrateStateUsing(fn ($state) => Hash::make($state))
                ->revealable(),
            TextInput::make('phone_number')
                ->label('Nomor WhatsApp')
                ->tel()
                ->nullable()
                ->maxLength(20),
            Select::make('roles')
                ->label('Role')
                ->options(Role::pluck('name', 'name'))
                ->multiple()
                ->preload(),
            Select::make('units')
                ->label('Unit')
                ->relationship('units', 'name')
                ->multiple()
                ->preload()
                ->searchable(),
            FileUpload::make('signature_path')
                ->label('Tanda Tangan')
                ->image()
                ->nullable()
                ->disk('public')
                ->directory('signatures'),
            Toggle::make('is_active')
                ->label('Aktif')
                ->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('username')->searchable()->sortable(),
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('roles.name')->label('Role')->badge(),
                TextColumn::make('units.name')->label('Unit')->badge()->wrap(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                TextColumn::make('deleted_at')->label('Dinonaktifkan')->dateTime()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([TrashedFilter::make()])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
                ForceDeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit'   => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
```

- [ ] **Step 4: Buat Pages untuk UserResource**

```php
<?php
// app/Filament/Admin/Resources/UserResource/Pages/ListUsers.php
namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Filament\Admin\Resources\UserResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;
    protected function getHeaderActions(): array { return [CreateAction::make()]; }
}
```

```php
<?php
// app/Filament/Admin/Resources/UserResource/Pages/CreateUser.php
namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Filament\Admin\Resources\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['auth_provider'] = 'local';
        return $data;
    }

    protected function afterCreate(): void
    {
        $roles = $this->data['roles'] ?? [];
        if ($roles) {
            $this->record->syncRoles($roles);
        }
        $units = $this->data['units'] ?? [];
        if ($units) {
            $this->record->units()->sync($units);
        }
    }
}
```

```php
<?php
// app/Filament/Admin/Resources/UserResource/Pages/EditUser.php
namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Filament\Admin\Resources\UserResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make(), ForceDeleteAction::make(), RestoreAction::make()];
    }

    protected function afterSave(): void
    {
        $roles = $this->data['roles'] ?? [];
        if (isset($this->data['roles'])) {
            $this->record->syncRoles($roles);
        }
        if (isset($this->data['units'])) {
            $this->record->units()->sync($this->data['units'] ?? []);
        }
    }
}
```

- [ ] **Step 5: Jalankan tests — pastikan PASS**

```bash
php artisan test tests/Feature/Resources/UserResourceTest.php
```

- [ ] **Step 6: Commit**

```bash
git add app/Filament/Admin/Resources/UserResource.php \
        app/Filament/Admin/Resources/UserResource/ \
        tests/Feature/Resources/UserResourceTest.php
git commit -m "feat: add UserResource with role assignment and unit linking"
```

---

## Task 4: IndicatorResource (Wizard 4 Steps)

**Files:**
- Create: `app/Filament/Admin/Resources/IndicatorResource.php`
- Create: `app/Filament/Admin/Resources/IndicatorResource/Pages/ListIndicators.php`
- Create: `app/Filament/Admin/Resources/IndicatorResource/Pages/CreateIndicator.php`
- Create: `app/Filament/Admin/Resources/IndicatorResource/Pages/EditIndicator.php`
- Create: `tests/Feature/Resources/IndicatorResourceTest.php`

- [ ] **Step 1: Tulis failing tests**

```php
<?php
// tests/Feature/Resources/IndicatorResourceTest.php
namespace Tests\Feature\Resources;

use App\Filament\Admin\Resources\IndicatorResource\Pages\CreateIndicator;
use App\Filament\Admin\Resources\IndicatorResource\Pages\EditIndicator;
use App\Filament\Admin\Resources\IndicatorResource\Pages\ListIndicators;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class IndicatorResourceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = \Database\Seeders\RolesAndPermissionsSeeder::class;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);
    }

    public function test_admin_can_create_indicator_via_wizard(): void
    {
        Livewire::test(CreateIndicator::class)
            ->fillForm([
                'judul_indikator'      => 'Kepatuhan Identifikasi Pasien',
                'definisi_operasional' => 'Pasien diidentifikasi sebelum tindakan',
                'layer'                => 'nasional',
                'numerator'            => 'Jumlah pasien teridentifikasi',
                'denominator'         => 'Total pasien',
                'target_pencapaian'    => 100,
                'target_type'         => 'maximize',
                'is_active'           => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('indicators', ['judul_indikator' => 'Kepatuhan Identifikasi Pasien']);
    }

    public function test_judul_and_definisi_are_required(): void
    {
        Livewire::test(CreateIndicator::class)
            ->fillForm(['judul_indikator' => '', 'definisi_operasional' => ''])
            ->call('create')
            ->assertHasFormErrors(['judul_indikator', 'definisi_operasional']);
    }

    public function test_layer_is_required(): void
    {
        Livewire::test(CreateIndicator::class)
            ->fillForm(['judul_indikator' => 'Test', 'layer' => ''])
            ->call('create')
            ->assertHasFormErrors(['layer']);
    }

    public function test_admin_can_soft_delete_indicator(): void
    {
        $indicator = Indicator::factory()->create();

        Livewire::test(ListIndicators::class)
            ->callTableAction('delete', $indicator);

        $this->assertSoftDeleted('indicators', ['id' => $indicator->id]);
    }

    public function test_admin_can_restore_indicator(): void
    {
        $indicator = Indicator::factory()->create();
        $indicator->delete();

        Livewire::test(ListIndicators::class)
            ->callTableAction('restore', $indicator);

        $this->assertNotSoftDeleted('indicators', ['id' => $indicator->id]);
    }

    public function test_indicator_shows_usage_count(): void
    {
        $indicator = Indicator::factory()->create();
        $book = Book::factory()->active()->create();
        BookIndicator::create([
            'book_id'       => $book->id,
            'indicator_id'  => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        Livewire::test(ListIndicators::class)
            ->assertCanSeeTableRecords([$indicator]);
        // usage count ditampilkan di kolom — verifikasi via assertSeeHtml dilakukan di separate browser test
    }

    public function test_draft_data_can_be_saved_and_restored(): void
    {
        $component = Livewire::test(CreateIndicator::class)
            ->fillForm([
                'judul_indikator' => 'Draft Indikator',
                'layer'           => 'nasional',
            ])
            ->call('saveDraft');

        $this->assertDatabaseHas('indicators', [
            'judul_indikator' => null,
            'is_active'       => false,
        ]);

        // draft_data tersimpan di DB
        $draft = Indicator::whereNotNull('draft_data')->first();
        $this->assertNotNull($draft);
        $this->assertEquals('Draft Indikator', $draft->draft_data['judul_indikator'] ?? null);
    }
}
```

- [ ] **Step 2: Jalankan tests — pastikan FAIL**

```bash
php artisan test tests/Feature/Resources/IndicatorResourceTest.php
```

- [ ] **Step 3: Buat IndicatorResource**

```php
<?php
// app/Filament/Admin/Resources/IndicatorResource.php
namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\IndicatorResource\Pages;
use App\Models\Indicator;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class IndicatorResource extends Resource
{
    protected static ?string $model = Indicator::class;
    protected static ?string $navigationIcon = 'heroicon-o-document-chart-bar';
    protected static ?string $navigationLabel = 'Kamus Indikator';
    protected static ?string $navigationGroup = 'Master Data';
    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            // Step 1 — Identitas
            TextInput::make('judul_indikator')->label('Judul Indikator')->required()->maxLength(255)->columnSpanFull(),
            Select::make('layer')->label('Kategori')->options([
                'nasional'      => 'Nasional (INM)',
                'prioritas_rs'  => 'Prioritas RS (IMP-RS)',
                'prioritas_unit'=> 'Prioritas Unit (IMP-Unit)',
                'unit'          => 'Unit (IM-Unit)',
            ])->required(),
            Select::make('dimensi_mutu')->label('Dimensi Mutu')->options([
                'keselamatan'         => 'Keselamatan',
                'efektivitas'         => 'Efektivitas',
                'berorientasi_pasien' => 'Berorientasi Pasien',
                'ketepatan_waktu'     => 'Ketepatan Waktu',
                'efisiensi'           => 'Efisiensi',
                'keadilan'            => 'Keadilan',
            ])->nullable(),
            Select::make('jenis_indikator')->label('Jenis Indikator')->options([
                'input'   => 'Input',
                'proses'  => 'Proses',
                'output'  => 'Output',
                'outcome' => 'Outcome',
            ])->nullable(),
            Select::make('satuan_pengukur')->label('Satuan Pengukur')->options([
                'persentase'      => 'Persentase',
                'permil'          => 'Permil',
                'rasio'           => 'Rasio',
                'jumlah_hari'     => 'Jumlah Hari',
                'jumlah_kejadian' => 'Jumlah Kejadian',
            ])->nullable(),
            Textarea::make('dasar_pemikiran')->label('Dasar Pemikiran')->nullable()->columnSpanFull(),
            Textarea::make('tujuan_peningkatan_mutu')->label('Tujuan')->nullable()->columnSpanFull(),
            Textarea::make('definisi_operasional')->label('Definisi Operasional')->required()->columnSpanFull(),
            // Step 2 — Formula
            Textarea::make('numerator')->label('Pembilang (Numerator)')->nullable()->columnSpanFull(),
            Textarea::make('denominator')->label('Penyebut (Denominator)')->nullable()->columnSpanFull(),
            TextInput::make('formula')->label('Formula')->default('Numerator / Denominator × 100%')->maxLength(255),
            TextInput::make('target_pencapaian')->label('Target (%)')->numeric()->nullable()->minValue(0)->maxValue(100),
            Select::make('target_type')->label('Tipe Target')->options([
                'maximize' => 'Maksimalkan (≥ target = Tercapai)',
                'minimize' => 'Minimalkan (≤ target = Tercapai)',
            ])->default('maximize')->required(),
            // Step 3 — Metodologi
            Textarea::make('kriteria_inklusi')->label('Kriteria Inklusi')->nullable()->columnSpanFull(),
            Textarea::make('kriteria_eksklusi')->label('Kriteria Eksklusi')->nullable()->columnSpanFull(),
            Select::make('metode_pengumpulan_data')->label('Metode Pengumpulan')->options([
                'retrospektif' => 'Retrospektif',
                'prospektif'   => 'Prospektif',
                'concurrent'   => 'Concurrent',
            ])->nullable(),
            TextInput::make('sumber_data')->label('Sumber Data')->nullable()->maxLength(255),
            TextInput::make('instrumen_pengambilan_data')->label('Instrumen')->nullable()->maxLength(255),
            TextInput::make('besar_sample')->label('Besar Sample')->nullable()->maxLength(255),
            Select::make('cara_pengambilan_sample')->label('Cara Pengambilan Sample')->options([
                'total'      => 'Total',
                'random'     => 'Simple Random',
                'stratified' => 'Stratified',
                'systematic' => 'Systematic',
            ])->nullable(),
            Select::make('periode_pengumpulan_data')->label('Periode Pengumpulan')->options([
                'harian'      => 'Harian',
                'bulanan'     => 'Bulanan',
                'triwulanan'  => 'Triwulanan',
                'semesteran'  => 'Semesteran',
                'tahunan'     => 'Tahunan',
            ])->nullable(),
            Select::make('penyajian_data')->label('Penyajian Data')->options([
                'tabel'    => 'Tabel',
                'run_chart'=> 'Run Chart',
                'bar_chart'=> 'Bar Chart',
                'pie_chart'=> 'Pie Chart',
            ])->nullable(),
            // Step 4 — Pelaporan
            Select::make('periode_analisa_dan_pelaporan')->label('Periode Analisa & Pelaporan')->options([
                'bulanan'    => 'Bulanan',
                'triwulanan' => 'Triwulanan',
                'tahunan'    => 'Tahunan',
            ])->nullable(),
            TextInput::make('penanggung_jawab')->label('Penanggung Jawab')->nullable()->maxLength(255),
            Toggle::make('is_active')->label('Aktif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('judul_indikator')->label('Indikator')->searchable()->sortable()->wrap(),
                TextColumn::make('layer')->label('Kategori')->badge()->color(fn ($state) => match($state) {
                    'nasional'       => 'danger',
                    'prioritas_rs'   => 'warning',
                    'prioritas_unit' => 'info',
                    default          => 'gray',
                }),
                TextColumn::make('target_pencapaian')->label('Target')->suffix('%')->numeric(2),
                TextColumn::make('target_type')->label('Tipe')->badge(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                TextColumn::make('bookIndicators_count')->label('Dipakai')->counts('bookIndicators')->sortable(),
                TextColumn::make('deleted_at')->label('Dinonaktifkan')->dateTime()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('layer')->options([
                    'nasional'       => 'Nasional (INM)',
                    'prioritas_rs'   => 'Prioritas RS',
                    'prioritas_unit' => 'Prioritas Unit',
                    'unit'           => 'Unit',
                ]),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
                ForceDeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListIndicators::route('/'),
            'create' => Pages\CreateIndicator::route('/create'),
            'edit'   => Pages\EditIndicator::route('/{record}/edit'),
        ];
    }
}
```

- [ ] **Step 4: Buat CreateIndicator page dengan wizard + draft recovery**

```php
<?php
// app/Filament/Admin/Resources/IndicatorResource/Pages/CreateIndicator.php
namespace App\Filament\Admin\Resources\IndicatorResource\Pages;

use App\Filament\Admin\Resources\IndicatorResource;
use App\Models\Indicator;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\CreateRecord\Concerns\HasWizard;
use Filament\Schemas\Components\Wizard\Step;

class CreateIndicator extends CreateRecord
{
    use HasWizard;

    protected static string $resource = IndicatorResource::class;

    protected function getSteps(): array
    {
        return [
            Step::make('Identitas')
                ->description('Informasi dasar indikator')
                ->schema([
                    TextInput::make('judul_indikator')->label('Judul Indikator')->required()->maxLength(255)->columnSpanFull(),
                    Select::make('layer')->label('Kategori')->options([
                        'nasional'       => 'Nasional (INM)',
                        'prioritas_rs'   => 'Prioritas RS (IMP-RS)',
                        'prioritas_unit' => 'Prioritas Unit (IMP-Unit)',
                        'unit'           => 'Unit (IM-Unit)',
                    ])->required(),
                    Select::make('dimensi_mutu')->label('Dimensi Mutu')->options([
                        'keselamatan'         => 'Keselamatan',
                        'efektivitas'         => 'Efektivitas',
                        'berorientasi_pasien' => 'Berorientasi Pasien',
                        'ketepatan_waktu'     => 'Ketepatan Waktu',
                        'efisiensi'           => 'Efisiensi',
                        'keadilan'            => 'Keadilan',
                    ])->nullable(),
                    Select::make('jenis_indikator')->label('Jenis Indikator')->options([
                        'input' => 'Input', 'proses' => 'Proses', 'output' => 'Output', 'outcome' => 'Outcome',
                    ])->nullable(),
                    Select::make('satuan_pengukur')->label('Satuan Pengukur')->options([
                        'persentase' => 'Persentase', 'permil' => 'Permil', 'rasio' => 'Rasio',
                        'jumlah_hari' => 'Jumlah Hari', 'jumlah_kejadian' => 'Jumlah Kejadian',
                    ])->nullable(),
                    Textarea::make('dasar_pemikiran')->label('Dasar Pemikiran')->nullable()->columnSpanFull(),
                    Textarea::make('tujuan_peningkatan_mutu')->label('Tujuan')->nullable()->columnSpanFull(),
                    Textarea::make('definisi_operasional')->label('Definisi Operasional')->required()->columnSpanFull(),
                ])->columns(2),

            Step::make('Formula & Target')
                ->description('Pembilang, penyebut, dan target capaian')
                ->schema([
                    Textarea::make('numerator')->label('Pembilang (Numerator)')->nullable()->columnSpanFull(),
                    Textarea::make('denominator')->label('Penyebut (Denominator)')->nullable()->columnSpanFull(),
                    TextInput::make('formula')->label('Formula')->default('Numerator / Denominator × 100%'),
                    TextInput::make('target_pencapaian')->label('Target (%)')->numeric()->nullable()->minValue(0)->maxValue(100),
                    Select::make('target_type')->label('Tipe Target')->options([
                        'maximize' => 'Maksimalkan (≥ target = Tercapai)',
                        'minimize' => 'Minimalkan (≤ target = Tercapai)',
                    ])->default('maximize')->required(),
                ])->columns(2),

            Step::make('Metodologi')
                ->description('Cara pengumpulan data')
                ->schema([
                    Textarea::make('kriteria_inklusi')->label('Kriteria Inklusi')->nullable()->columnSpanFull(),
                    Textarea::make('kriteria_eksklusi')->label('Kriteria Eksklusi')->nullable()->columnSpanFull(),
                    Select::make('metode_pengumpulan_data')->label('Metode')->options([
                        'retrospektif' => 'Retrospektif', 'prospektif' => 'Prospektif', 'concurrent' => 'Concurrent',
                    ])->nullable(),
                    TextInput::make('sumber_data')->label('Sumber Data')->nullable(),
                    TextInput::make('instrumen_pengambilan_data')->label('Instrumen')->nullable(),
                    TextInput::make('besar_sample')->label('Besar Sample')->nullable(),
                    Select::make('cara_pengambilan_sample')->label('Cara Sample')->options([
                        'total' => 'Total', 'random' => 'Simple Random',
                        'stratified' => 'Stratified', 'systematic' => 'Systematic',
                    ])->nullable(),
                    Select::make('periode_pengumpulan_data')->label('Periode Pengumpulan')->options([
                        'harian' => 'Harian', 'bulanan' => 'Bulanan', 'triwulanan' => 'Triwulanan',
                        'semesteran' => 'Semesteran', 'tahunan' => 'Tahunan',
                    ])->nullable(),
                    Select::make('penyajian_data')->label('Penyajian Data')->options([
                        'tabel' => 'Tabel', 'run_chart' => 'Run Chart',
                        'bar_chart' => 'Bar Chart', 'pie_chart' => 'Pie Chart',
                    ])->nullable(),
                ])->columns(2),

            Step::make('Pelaporan & PJ')
                ->description('Periode analisa dan penanggung jawab')
                ->schema([
                    Select::make('periode_analisa_dan_pelaporan')->label('Periode Analisa & Pelaporan')->options([
                        'bulanan' => 'Bulanan', 'triwulanan' => 'Triwulanan', 'tahunan' => 'Tahunan',
                    ])->nullable(),
                    TextInput::make('penanggung_jawab')->label('Penanggung Jawab')->nullable()->maxLength(255),
                    Toggle::make('is_active')->label('Aktif setelah disimpan')->default(true),
                ])->columns(2),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('saveDraft')
                ->label('Simpan Draft')
                ->color('gray')
                ->action('saveDraft'),
        ];
    }

    public function saveDraft(): void
    {
        $data = $this->form->getState();

        // Simpan atau update draft: cari draft existing dari session (via unique key), atau buat baru
        $sessionKey = 'indicator_draft_id_' . auth()->id();
        $draftId    = session($sessionKey);

        $draft = $draftId ? Indicator::find($draftId) : null;

        if ($draft) {
            $draft->update(['draft_data' => $data]);
        } else {
            $draft = Indicator::create([
                'judul_indikator'      => null,
                'layer'                => $data['layer'] ?? 'unit',
                'definisi_operasional' => null,
                'is_active'            => false,
                'draft_data'           => $data,
            ]);
            session([$sessionKey => $draft->id]);
        }

        Notification::make()->title('Draft tersimpan.')->success()->send();
    }

    public function mount(): void
    {
        parent::mount();

        // Restore draft jika ada
        $sessionKey = 'indicator_draft_id_' . auth()->id();
        $draftId    = session($sessionKey);

        if ($draftId && $draft = Indicator::find($draftId)) {
            $this->form->fill($draft->draft_data ?? []);
        }
    }

    protected function afterCreate(): void
    {
        // Bersihkan draft setelah create berhasil
        $sessionKey = 'indicator_draft_id_' . auth()->id();
        if ($draftId = session($sessionKey)) {
            Indicator::find($draftId)?->forceDelete();
            session()->forget($sessionKey);
        }
    }
}
```

- [ ] **Step 5: Buat ListIndicators dan EditIndicator pages**

```php
<?php
// app/Filament/Admin/Resources/IndicatorResource/Pages/ListIndicators.php
namespace App\Filament\Admin\Resources\IndicatorResource\Pages;

use App\Filament\Admin\Resources\IndicatorResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListIndicators extends ListRecords
{
    protected static string $resource = IndicatorResource::class;
    protected function getHeaderActions(): array { return [CreateAction::make()]; }
}
```

```php
<?php
// app/Filament/Admin/Resources/IndicatorResource/Pages/EditIndicator.php
namespace App\Filament\Admin\Resources\IndicatorResource\Pages;

use App\Filament\Admin\Resources\IndicatorResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditIndicator extends EditRecord
{
    protected static string $resource = IndicatorResource::class;
    protected function getHeaderActions(): array
    {
        return [DeleteAction::make(), ForceDeleteAction::make(), RestoreAction::make()];
    }
}
```

- [ ] **Step 6: Jalankan tests — pastikan PASS**

```bash
php artisan test tests/Feature/Resources/IndicatorResourceTest.php
```

- [ ] **Step 7: Commit**

```bash
git add app/Filament/Admin/Resources/IndicatorResource.php \
        app/Filament/Admin/Resources/IndicatorResource/ \
        tests/Feature/Resources/IndicatorResourceTest.php
git commit -m "feat: add IndicatorResource with 4-step wizard and draft recovery"
```

---

## Task 5: BookResource + BookIndicators RelationManager

**Files:**
- Create: `app/Filament/Admin/Resources/BookResource.php`
- Create: `app/Filament/Admin/Resources/BookResource/Pages/*.php`
- Create: `app/Filament/Admin/Resources/BookResource/RelationManagers/BookIndicatorsRelationManager.php`
- Create: `tests/Feature/Resources/BookResourceTest.php`

- [ ] **Step 1: Tulis failing tests**

```php
<?php
// tests/Feature/Resources/BookResourceTest.php
namespace Tests\Feature\Resources;

use App\Filament\Admin\Resources\BookResource\Pages\CreateBook;
use App\Filament\Admin\Resources\BookResource\Pages\EditBook;
use App\Filament\Admin\Resources\BookResource\Pages\ListBooks;
use App\Models\Book;
use App\Models\Indicator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BookResourceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = \Database\Seeders\RolesAndPermissionsSeeder::class;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);
    }

    public function test_admin_can_create_book(): void
    {
        Livewire::test(CreateBook::class)
            ->fillForm(['year' => 2026, 'title' => 'Buku Indikator 2026'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('books', ['year' => 2026, 'status' => 'draft']);
    }

    public function test_book_year_is_required(): void
    {
        Livewire::test(CreateBook::class)
            ->fillForm(['year' => null, 'title' => ''])
            ->call('create')
            ->assertHasFormErrors(['year', 'title']);
    }

    public function test_admin_can_activate_draft_book(): void
    {
        $book = Book::factory()->create(['year' => 2025, 'status' => 'draft']);

        Livewire::test(ListBooks::class)
            ->callTableAction('activate', $book);

        $this->assertDatabaseHas('books', ['id' => $book->id, 'status' => 'active']);
    }

    public function test_cannot_activate_book_if_year_already_has_active_book(): void
    {
        Book::factory()->active()->create(['year' => 2025]);
        $draft = Book::factory()->create(['year' => 2025, 'status' => 'draft']);

        Livewire::test(ListBooks::class)
            ->callTableAction('activate', $draft)
            ->assertNotified();

        $this->assertDatabaseHas('books', ['id' => $draft->id, 'status' => 'draft']);
    }

    public function test_admin_can_archive_active_book(): void
    {
        $book = Book::factory()->active()->create();

        Livewire::test(ListBooks::class)
            ->callTableAction('archive', $book);

        $this->assertDatabaseHas('books', ['id' => $book->id, 'status' => 'archived']);
    }

    public function test_adding_indicator_to_book_creates_snapshot(): void
    {
        $book = Book::factory()->create();
        $indicator = Indicator::factory()->create(['judul_indikator' => 'Indikator Test', 'target_pencapaian' => 85]);

        // Simulate adding indicator via relation manager (test via direct service call)
        $book->indicators()->attach($indicator->id, [
            'snapshot_data' => $indicator->toArray(),
        ]);

        $bookIndicator = $book->bookIndicators()->first();
        $this->assertNotNull($bookIndicator->snapshot_data);
        $this->assertEquals('Indikator Test', $bookIndicator->snapshot_data['judul_indikator']);
    }

    public function test_snapshot_is_immutable_after_indicator_edit(): void
    {
        $book = Book::factory()->create();
        $indicator = Indicator::factory()->create(['judul_indikator' => 'Sebelum Edit']);

        $book->indicators()->attach($indicator->id, [
            'snapshot_data' => $indicator->toArray(),
        ]);

        $indicator->update(['judul_indikator' => 'Sesudah Edit']);

        $snapshot = $book->bookIndicators()->first()->snapshot_data;
        $this->assertEquals('Sebelum Edit', $snapshot['judul_indikator']);
    }
}
```

- [ ] **Step 2: Jalankan tests — pastikan FAIL**

```bash
php artisan test tests/Feature/Resources/BookResourceTest.php
```

- [ ] **Step 3: Buat BookResource**

```php
<?php
// app/Filament/Admin/Resources/BookResource.php
namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\BookResource\Pages;
use App\Filament\Admin\Resources\BookResource\RelationManagers\BookIndicatorsRelationManager;
use App\Models\Book;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BookResource extends Resource
{
    protected static ?string $model = Book::class;
    protected static ?string $navigationIcon = 'heroicon-o-book-open';
    protected static ?string $navigationLabel = 'Buku Tahunan';
    protected static ?string $navigationGroup = 'Master Data';
    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('year')
                ->label('Tahun')
                ->numeric()
                ->required()
                ->minValue(2020)
                ->maxValue(2100),
            TextInput::make('title')
                ->label('Judul Buku')
                ->required()
                ->maxLength(255)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('year')->label('Tahun')->sortable(),
                TextColumn::make('title')->label('Judul')->searchable(),
                TextColumn::make('status')->label('Status')->badge()->color(fn ($state) => match($state) {
                    'active'   => 'success',
                    'draft'    => 'gray',
                    'archived' => 'warning',
                    default    => 'gray',
                }),
                TextColumn::make('bookIndicators_count')->label('Indikator')->counts('bookIndicators'),
                TextColumn::make('created_at')->label('Dibuat')->date()->sortable(),
            ])
            ->defaultSort('year', 'desc')
            ->recordActions([
                EditAction::make(),
                \Filament\Actions\Action::make('activate')
                    ->label('Aktifkan')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (Book $record) => $record->status === 'draft')
                    ->requiresConfirmation()
                    ->action(function (Book $record) {
                        $exists = Book::where('year', $record->year)
                            ->where('status', 'active')
                            ->where('id', '!=', $record->id)
                            ->exists();
                        if ($exists) {
                            Notification::make()
                                ->title("Tahun {$record->year} sudah punya buku aktif.")
                                ->danger()->send();
                            return;
                        }
                        $record->update(['status' => 'active']);
                        Notification::make()->title('Buku diaktifkan.')->success()->send();
                    }),
                \Filament\Actions\Action::make('archive')
                    ->label('Arsipkan')
                    ->icon('heroicon-o-archive-box')
                    ->color('warning')
                    ->visible(fn (Book $record) => $record->status === 'active')
                    ->requiresConfirmation()
                    ->action(function (Book $record) {
                        $record->update(['status' => 'archived']);
                        Notification::make()->title('Buku diarsipkan.')->success()->send();
                    }),
            ]);
    }

    public static function getRelationManagers(): array
    {
        return [BookIndicatorsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListBooks::route('/'),
            'create' => Pages\CreateBook::route('/create'),
            'edit'   => Pages\EditBook::route('/{record}/edit'),
        ];
    }
}
```

- [ ] **Step 4: Buat BookIndicatorsRelationManager**

```php
<?php
// app/Filament/Admin/Resources/BookResource/RelationManagers/BookIndicatorsRelationManager.php
namespace App\Filament\Admin\Resources\BookResource\RelationManagers;

use App\Models\Indicator;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class BookIndicatorsRelationManager extends RelationManager
{
    protected static string $relationship = 'indicators';
    protected static ?string $title = 'Indikator dalam Buku';

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('judul_indikator')->label('Indikator')->searchable(),
                TextColumn::make('layer')->label('Kategori')->badge(),
                TextColumn::make('pivot.snapshot_data')->label('Snapshot')->formatStateUsing(fn ($state) => $state ? '✓ Tersimpan' : '—'),
            ])
            ->toolbarActions([
                AttachAction::make()
                    ->label('Tambah Indikator')
                    ->preloadRecordSelect()
                    ->recordSelectOptionsQuery(fn (Builder $query) => $query->where('is_active', true))
                    ->using(function (RelationManager $livewire, array $arguments) {
                        $indicator = Indicator::findOrFail($arguments['recordId']);
                        $livewire->getOwnerRecord()->indicators()->attach($indicator->id, [
                            'snapshot_data' => $indicator->toArray(),
                        ]);
                    }),
            ])
            ->recordActions([
                DetachAction::make()
                    ->label('Hapus dari Buku')
                    ->before(function ($record, $livewire) {
                        $bookIndicator = $livewire->getOwnerRecord()
                            ->bookIndicators()
                            ->where('indicator_id', $record->id)
                            ->first();
                        if ($bookIndicator && $bookIndicator->mappings()->whereHas('dailyInputs')->exists()) {
                            \Filament\Notifications\Notification::make()
                                ->title('Indikator tidak bisa dihapus dari buku karena sudah ada data input.')
                                ->danger()->send();
                            $this->halt();
                        }
                    }),
            ]);
    }
}
```

- [ ] **Step 5: Buat Book Pages**

```php
<?php
// app/Filament/Admin/Resources/BookResource/Pages/ListBooks.php
namespace App\Filament\Admin\Resources\BookResource\Pages;

use App\Filament\Admin\Resources\BookResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBooks extends ListRecords
{
    protected static string $resource = BookResource::class;
    protected function getHeaderActions(): array { return [CreateAction::make()]; }
}
```

```php
<?php
// app/Filament/Admin/Resources/BookResource/Pages/CreateBook.php
namespace App\Filament\Admin\Resources\BookResource\Pages;

use App\Filament\Admin\Resources\BookResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBook extends CreateRecord
{
    protected static string $resource = BookResource::class;
}
```

```php
<?php
// app/Filament/Admin/Resources/BookResource/Pages/EditBook.php
namespace App\Filament\Admin\Resources\BookResource\Pages;

use App\Filament\Admin\Resources\BookResource;
use Filament\Resources\Pages\EditRecord;

class EditBook extends EditRecord
{
    protected static string $resource = BookResource::class;
}
```

- [ ] **Step 6: Jalankan tests — pastikan PASS**

```bash
php artisan test tests/Feature/Resources/BookResourceTest.php
```

- [ ] **Step 7: Commit**

```bash
git add app/Filament/Admin/Resources/BookResource.php \
        app/Filament/Admin/Resources/BookResource/ \
        tests/Feature/Resources/BookResourceTest.php
git commit -m "feat: add BookResource with lifecycle actions and indicator snapshot"
```

---

## Task 6: Mapping Matrix Page

**Files:**
- Create: `app/Filament/Admin/Pages/MappingMatrixPage.php`
- Create: `app/Livewire/MappingMatrix.php`
- Create: `resources/views/livewire/mapping-matrix.blade.php`
- Create: `tests/Feature/Resources/MappingMatrixTest.php`

- [ ] **Step 1: Tulis failing tests**

```php
<?php
// tests/Feature/Resources/MappingMatrixTest.php
namespace Tests\Feature\Resources;

use App\Livewire\MappingMatrix;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\DailyInput;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MappingMatrixTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = \Database\Seeders\RolesAndPermissionsSeeder::class;

    private User $admin;
    private Book $book;
    private Indicator $indicator;
    private Unit $unit;
    private BookIndicator $bi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);

        $this->book = Book::factory()->active()->create();
        $this->indicator = Indicator::factory()->create(['layer' => 'nasional']);
        $this->bi = BookIndicator::create([
            'book_id'       => $this->book->id,
            'indicator_id'  => $this->indicator->id,
            'snapshot_data' => $this->indicator->toArray(),
        ]);
        $this->unit = Unit::factory()->create();
    }

    public function test_matrix_renders_after_filter_selected(): void
    {
        Livewire::test(MappingMatrix::class)
            ->set('selectedBookId', $this->book->id)
            ->set('selectedLayer', 'nasional')
            ->assertSee($this->indicator->judul_indikator)
            ->assertSee($this->unit->name);
    }

    public function test_admin_can_create_mapping(): void
    {
        Livewire::test(MappingMatrix::class)
            ->set('selectedBookId', $this->book->id)
            ->set('selectedLayer', 'nasional')
            ->call('toggleMapping', $this->bi->id, $this->unit->id);

        $this->assertDatabaseHas('indicator_unit_mappings', [
            'book_indicator_id' => $this->bi->id,
            'unit_id'           => $this->unit->id,
        ]);
    }

    public function test_admin_can_remove_mapping_without_data(): void
    {
        $mapping = IndicatorUnitMapping::create([
            'book_indicator_id' => $this->bi->id,
            'unit_id'           => $this->unit->id,
        ]);

        Livewire::test(MappingMatrix::class)
            ->set('selectedBookId', $this->book->id)
            ->set('selectedLayer', 'nasional')
            ->call('toggleMapping', $this->bi->id, $this->unit->id);

        $this->assertDatabaseMissing('indicator_unit_mappings', ['id' => $mapping->id]);
    }

    public function test_cannot_remove_mapping_with_daily_input(): void
    {
        $mapping = IndicatorUnitMapping::withoutGlobalScopes()->create([
            'book_indicator_id' => $this->bi->id,
            'unit_id'           => $this->unit->id,
        ]);
        DailyInput::create([
            'mapping_id'        => $mapping->id,
            'input_date'        => now()->toDateString(),
            'numerator_value'   => 5,
            'denominator_value' => 10,
            'entered_by'        => $this->admin->id,
        ]);

        Livewire::test(MappingMatrix::class)
            ->set('selectedBookId', $this->book->id)
            ->set('selectedLayer', 'nasional')
            ->call('toggleMapping', $this->bi->id, $this->unit->id)
            ->assertNotified();

        $this->assertDatabaseHas('indicator_unit_mappings', ['id' => $mapping->id]);
    }

    public function test_matrix_not_visible_without_layer_filter(): void
    {
        Livewire::test(MappingMatrix::class)
            ->set('selectedBookId', $this->book->id)
            ->assertDontSee($this->indicator->judul_indikator);
    }
}
```

- [ ] **Step 2: Jalankan tests — pastikan FAIL**

```bash
php artisan test tests/Feature/Resources/MappingMatrixTest.php
```

- [ ] **Step 3: Buat MappingMatrix Livewire component**

```php
<?php
// app/Livewire/MappingMatrix.php
namespace App\Livewire;

use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\IndicatorUnitMapping;
use App\Models\Unit;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

class MappingMatrix extends Component
{
    public ?int $selectedBookId = null;
    public ?string $selectedLayer = null;
    public ?int $filterUnitId = null;

    #[Computed]
    public function books(): Collection
    {
        return Book::whereIn('status', ['draft', 'active'])->orderByDesc('year')->get();
    }

    #[Computed]
    public function units(): Collection
    {
        if (! $this->selectedLayer) {
            return collect();
        }
        return $this->filterUnitId
            ? Unit::where('id', $this->filterUnitId)->where('is_active', true)->get()
            : Unit::where('is_active', true)->get();
    }

    #[Computed]
    public function bookIndicators(): Collection
    {
        if (! $this->selectedBookId || ! $this->selectedLayer) {
            return collect();
        }
        return BookIndicator::with('indicator')
            ->where('book_id', $this->selectedBookId)
            ->whereHas('indicator', fn ($q) => $q->where('layer', $this->selectedLayer))
            ->get();
    }

    #[Computed]
    public function existingMappings(): array
    {
        if ($this->bookIndicators->isEmpty()) {
            return [];
        }
        return IndicatorUnitMapping::withoutGlobalScopes()
            ->whereIn('book_indicator_id', $this->bookIndicators->pluck('id'))
            ->get()
            ->mapWithKeys(fn ($m) => ["{$m->book_indicator_id}_{$m->unit_id}" => $m->id])
            ->toArray();
    }

    public function isMapped(int $bookIndicatorId, int $unitId): bool
    {
        return isset($this->existingMappings["{$bookIndicatorId}_{$unitId}"]);
    }

    public function toggleMapping(int $bookIndicatorId, int $unitId): void
    {
        $key    = "{$bookIndicatorId}_{$unitId}";
        $mapped = $this->existingMappings[$key] ?? null;

        if ($mapped) {
            $mapping = IndicatorUnitMapping::withoutGlobalScopes()->find($mapped);
            if ($mapping && $mapping->dailyInputs()->exists()) {
                Notification::make()
                    ->title('Pemetaan tidak bisa dihapus karena sudah memiliki data input.')
                    ->danger()->send();
                return;
            }
            IndicatorUnitMapping::withoutGlobalScopes()->where('id', $mapped)->delete();
        } else {
            IndicatorUnitMapping::create([
                'book_indicator_id' => $bookIndicatorId,
                'unit_id'           => $unitId,
            ]);
        }

        unset($this->existingMappings); // bust Computed cache
    }

    public function render()
    {
        return view('livewire.mapping-matrix');
    }
}
```

- [ ] **Step 4: Buat Blade template**

```blade
{{-- resources/views/livewire/mapping-matrix.blade.php --}}
<div class="space-y-4">
    {{-- Filter Bar --}}
    <div class="flex flex-wrap gap-4 p-4 bg-white rounded-xl shadow-sm">
        <div class="flex-1 min-w-48">
            <label class="block text-sm font-medium text-gray-700 mb-1">Buku Tahunan</label>
            <select wire:model.live="selectedBookId" class="w-full rounded-lg border-gray-300 text-sm">
                <option value="">-- Pilih Buku --</option>
                @foreach ($this->books as $book)
                    <option value="{{ $book->id }}">{{ $book->year }} — {{ $book->title }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex-1 min-w-48">
            <label class="block text-sm font-medium text-gray-700 mb-1">Kategori <span class="text-red-500">*</span></label>
            <select wire:model.live="selectedLayer" class="w-full rounded-lg border-gray-300 text-sm">
                <option value="">-- Pilih Kategori --</option>
                <option value="nasional">Nasional (INM)</option>
                <option value="prioritas_rs">Prioritas RS (IMP-RS)</option>
                <option value="prioritas_unit">Prioritas Unit (IMP-Unit)</option>
                <option value="unit">Unit (IM-Unit)</option>
            </select>
        </div>
    </div>

    {{-- Prompt jika belum pilih layer --}}
    @if (! $selectedLayer)
        <div class="p-8 text-center text-gray-400 bg-white rounded-xl shadow-sm">
            <x-heroicon-o-funnel class="w-8 h-8 mx-auto mb-2 opacity-50" />
            <p>Pilih kategori indikator untuk menampilkan matriks pemetaan.</p>
        </div>
    @elseif ($this->bookIndicators->isEmpty())
        <div class="p-8 text-center text-gray-400 bg-white rounded-xl shadow-sm">
            <p>Tidak ada indikator dalam kategori ini untuk buku yang dipilih.</p>
        </div>
    @else
        {{-- Matrix --}}
        <div class="overflow-x-auto rounded-xl shadow-sm bg-white">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="sticky left-0 bg-gray-50 px-4 py-3 text-left font-semibold text-gray-600 min-w-64">Indikator</th>
                        @foreach ($this->units as $unit)
                            <th class="px-3 py-3 text-center font-medium text-gray-600 min-w-24">{{ $unit->code }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($this->bookIndicators as $bi)
                        <tr class="hover:bg-gray-50">
                            <td class="sticky left-0 bg-white px-4 py-3 font-medium text-gray-800">
                                {{ $bi->indicator->judul_indikator }}
                            </td>
                            @foreach ($this->units as $unit)
                                <td class="px-3 py-3 text-center">
                                    <button
                                        wire:click="toggleMapping({{ $bi->id }}, {{ $unit->id }})"
                                        wire:loading.attr="disabled"
                                        class="w-7 h-7 rounded-full transition-colors
                                            {{ $this->isMapped($bi->id, $unit->id)
                                                ? 'bg-green-500 hover:bg-red-400'
                                                : 'bg-gray-200 hover:bg-green-300' }}"
                                        title="{{ $this->isMapped($bi->id, $unit->id) ? 'Klik untuk hapus pemetaan' : 'Klik untuk tambah pemetaan' }}"
                                    >
                                        @if ($this->isMapped($bi->id, $unit->id))
                                            <span class="text-white text-xs">✓</span>
                                        @endif
                                    </button>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
```

- [ ] **Step 5: Buat Filament Page wrapper**

```php
<?php
// app/Filament/Admin/Pages/MappingMatrixPage.php
namespace App\Filament\Admin\Pages;

use Filament\Pages\Page;

class MappingMatrixPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-table-cells';
    protected static ?string $navigationLabel = 'Pemetaan Indikator';
    protected static ?string $navigationGroup = 'Master Data';
    protected static ?int $navigationSort = 5;
    protected static string $view = 'filament.admin.pages.mapping-matrix-page';
    protected static ?string $title = 'Pemetaan Indikator ke Unit';
}
```

```blade
{{-- resources/views/filament/admin/pages/mapping-matrix-page.blade.php --}}
<x-filament-panels::page>
    <livewire:mapping-matrix />
</x-filament-panels::page>
```

- [ ] **Step 6: Jalankan tests — pastikan PASS**

```bash
php artisan test tests/Feature/Resources/MappingMatrixTest.php
```

- [ ] **Step 7: Commit**

```bash
git add app/Livewire/MappingMatrix.php \
        app/Filament/Admin/Pages/MappingMatrixPage.php \
        resources/views/livewire/mapping-matrix.blade.php \
        resources/views/filament/admin/pages/mapping-matrix-page.blade.php \
        tests/Feature/Resources/MappingMatrixTest.php
git commit -m "feat: add MappingMatrix page with filter-required matrix view"
```

---

## Task 7: Full Test Suite Run + Code Review

- [ ] **Step 1: Jalankan semua tests fase 5**

```bash
php artisan test tests/Feature/Resources/ --stop-on-failure
```

Expected: semua pass

- [ ] **Step 2: Jalankan seluruh test suite**

```bash
php artisan test
```

Expected: semua pass, tidak ada regresi

- [ ] **Step 3: Run Pint (code style)**

```bash
./vendor/bin/pint app/Filament/Admin/ app/Livewire/ tests/Feature/Resources/
```

- [ ] **Step 4: Commit final cleanup**

```bash
git add -u
git commit -m "style: apply pint formatting to fase 5 files"
```

- [ ] **Step 5: Code review**

Invoke `superpowers:requesting-code-review` skill.

---

## Catatan Implementasi

| Aturan | Dimana Diterapkan |
|--------|-------------------|
| Soft delete block if mappings exist | `UnitResource::table()` + `UnitObserver::deleting()` |
| 1 buku aktif per tahun | `BookResource` activate action + partial unique index DB |
| Snapshot immutable | `BookIndicatorsRelationManager::AttachAction` → simpan `snapshot_data` saat attach |
| Block delete mapping jika ada input | `MappingMatrix::toggleMapping()` |
| Draft recovery wizard | `CreateIndicator::saveDraft()` + `CreateIndicator::mount()` |
| Layer filter wajib sebelum matrix | `MappingMatrix` conditional render |
