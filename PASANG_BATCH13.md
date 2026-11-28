# Batch 13: Desain Cetakan

Zip ini TIDAK menimpa routes/web/panel.php maupun Navigation.php (versi di sandbox lebih lama dari punya Anda). Tambahkan tiga hal ini sendiri.

## 1. routes/web/panel.php

Tambah di bagian `use`:

```php
use App\Http\Controllers\Web\Settings\PrintTemplateController;
```

Tambah di dalam grup route panel (tempat blok master lain berada):

```php
Route::prefix('pengaturan/desain-cetakan')->name('settings.print-templates.')->group(function () {
    Route::get('/', [PrintTemplateController::class, 'index'])->middleware('feature.web:desain_cetakan,view')->name('index');
    Route::get('baru', [PrintTemplateController::class, 'create'])->middleware('feature.web:desain_cetakan,create')->name('create');
    Route::post('/', [PrintTemplateController::class, 'store'])->middleware('feature.web:desain_cetakan,create')->name('store');
    Route::get('{id}/ubah', [PrintTemplateController::class, 'edit'])->whereNumber('id')->middleware('feature.web:desain_cetakan,update')->name('edit');
    Route::put('{id}', [PrintTemplateController::class, 'update'])->whereNumber('id')->middleware('feature.web:desain_cetakan,update')->name('update');
    Route::delete('{id}', [PrintTemplateController::class, 'destroy'])->whereNumber('id')->middleware('feature.web:desain_cetakan,delete')->name('destroy');
});
```

## 2. app/Support/Web/Navigation.php (grup Pengaturan)

```php
['label' => 'Desain Cetakan', 'route' => 'web.settings.print-templates.index', 'match' => 'web.settings.print-templates.*', 'fitur' => 'desain_cetakan'],
```

## 3. Jalankan

```powershell
php artisan optimize:clear
php artisan test --filter=PrintTemplateWebTest
```

Catatan: PrintTemplateService baru dipakai halaman Web. API (B9MasterController) belum dialihkan ke service ini.
