<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_rejection_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('title')->unique();
            $table->unsignedInteger('position');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('listing_rejections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('admin_name');
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('listing_rejection_selections', function (Blueprint $table) {
            $table->foreignId('listing_rejection_id')->constrained(indexName: 'listing_rejection_selection_decision_fk')->cascadeOnDelete();
            $table->foreignId('listing_rejection_reason_id')->constrained(indexName: 'listing_rejection_selection_reason_fk')->restrictOnDelete();
            $table->string('title');
            $table->primary(['listing_rejection_id', 'listing_rejection_reason_id'], 'listing_rejection_selections_pk');
        });

        foreach ([
            'تصاویر نامناسب یا غیرواقعی',
            'وجود لوگو یا واترمارک تبلیغاتی در تصویر',
            'استفاده از تصاویر سایر سایت‌ها یا فروشندگان',
            'درج شماره تماس، آدرس سایت یا لینک شبکه‌های اجتماعی در تصاویر',
            'مشخصات فنی یا اطلاعات نادرست محصول',
            'مغایرت قیمت با اطلاعات یا شرایط اعلام‌شده',
            'آگهی تکراری',
            'ثبت کالای غیرمجاز',
            'محتوای نامناسب یا مغایر با قوانین دیجی‌استوکی',
            'عدم تطابق تصاویر با محصول واقعی',
            'اطلاعات ناقص آگهی',
            'سایر موارد',
        ] as $index => $title) {
            DB::table('listing_rejection_reasons')->insert([
                'title' => $title, 'position' => ($index + 1) * 10, 'active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_rejection_selections');
        Schema::dropIfExists('listing_rejections');
        Schema::dropIfExists('listing_rejection_reasons');
    }
};
