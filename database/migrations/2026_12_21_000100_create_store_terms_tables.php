<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_terms_versions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('version')->unique();
            $table->string('title');
            $table->text('body');
            $table->boolean('reaccept_required')->default(false);
            $table->timestamp('published_at')->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('store_terms_acceptances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_terms_version_id')->constrained('store_terms_versions')->restrictOnDelete();
            $table->timestamp('accepted_at');
            $table->unique(['user_id', 'store_terms_version_id']);
        });

        DB::table('store_terms_versions')->insert([
            'version' => 1,
            'title' => 'شرایط و قوانین ثبت فروشگاه',
            'body' => "۱. اطلاعات هویتی و مشخصات فروشگاه باید صحیح، به‌روز و مطابق مدارک معتبر کسب باشد.\n\n۲. مسئولیت صحت اطلاعات آگهی‌ها، قیمت، وضعیت کالا و تصاویر بر عهده فروشگاه است.\n\n۳. فروشگاه باید از انتشار آگهی گمراه‌کننده، محتوای غیرمجاز و اطلاعات شخصی دیگران بدون اجازه خودداری کند.\n\n۴. مدارک و اطلاعات تماس باید در صورت تغییر به‌روز شوند. اطلاعات ارائه‌شده برای بررسی و مدیریت درخواست استفاده می‌شود.\n\n۵. دیجی‌استوکی می‌تواند درخواست یا آگهی ناقض مقررات را برای بررسی محدود کند و نتیجه را از طریق پنل اطلاع دهد.",
            'reaccept_required' => false,
            'published_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('store_terms_acceptances');
        Schema::dropIfExists('store_terms_versions');
    }
};
