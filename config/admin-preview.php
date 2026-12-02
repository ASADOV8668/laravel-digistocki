<?php

// These are planning forms only. Nothing here configures the public application.
$n = fn ($label, $max = 1000000000000) => ['label'=>$label,'type'=>'number','rules'=>['required','integer','min:0','max:'.$max]];
$t = fn ($label) => ['label'=>$label,'type'=>'textarea','rules'=>['nullable','string','max:3000']];
$s = fn ($label,$options) => ['label'=>$label,'type'=>'select','options'=>$options,'rules'=>['required','in:'.implode(',',array_keys($options))]];
$d = fn ($label) => ['label'=>$label,'type'=>'date','rules'=>['required','date_format:Y-m-d']];
$store = ['label'=>'فروشگاه مرجع (اختیاری)','type'=>'store','rules'=>['nullable','integer','exists:seller_stores,id']];
$money = ['original'=>$n('مبلغ اصلی (تومان)'), 'discount'=>$n('تخفیف (تومان)'), 'balance'=>$n('موجودی فرضی کیف پول (تومان)')];
return [
    'packages'=>['title'=>'طراحی بسته‌های آگهی','module'=>'listing-packages','fields'=>[
        'code'=>['label'=>'کد پیشنهادی بسته','type'=>'text','rules'=>['required','string','max:80']],
        'type'=>$s('نوع بسته',['quantity'=>'تعدادی','time'=>'زمانی','combined'=>'ترکیبی','professional'=>'حرفه‌ای','exclusive'=>'اختصاصی']),
        'quota'=>$n('سهمیه کل انتشار',1000000),'active_limit'=>$n('سقف آگهی فعال',1000000),'duration'=>$n('اعتبار بسته (روز)',3650),
        'price'=>$n('قیمت اصلی (تومان)'),'sale_price'=>$n('قیمت فروش (تومان)'),
        'categories'=>$t('دسته‌های مجاز'),'features'=>$t('امکانات تبلیغاتی همراه'),'description'=>$t('توضیحات'),
    ]],
    'quotas'=>['title'=>'پیش‌نمایش سهمیه فروشگاه','module'=>'listing-packages','fields'=>[
        'store_id'=>$store,'quota'=>$n('سهمیه کل',1000000),'consumed'=>$n('مصرف فرضی',1000000),'active_limit'=>$n('سقف فعال هم‌زمان',1000000),'active_count'=>$n('آگهی فعال فرضی',1000000),
        'transition'=>$s('پیشنهاد برای فروشگاه بدون بسته',['unlimited'=>'حفظ دسترسی فعلی','grace'=>'مهلت انتقال','blocked'=>'توقف انتشار پس از راه‌اندازی']),
        'notes'=>$t('قواعد اختصاصی پیشنهادی'),
    ]],
    'renewals'=>['title'=>'طراحی تمدید و انقضا','module'=>'listing-packages','fields'=>[
        'store_id'=>$store,'starts_at'=>$d('شروع اعتبار (میلادی)'),'ends_at'=>$d('پایان اعتبار (میلادی)'),
        'listing_duration'=>$n('مدت اعتبار خود آگهی (روز)',3650),
        'expiry_policy'=>$s('سیاست پیشنهادی پس از انقضا',['retain'=>'حفظ آگهی‌های موجود','disable'=>'غیرفعال‌سازی','renewal'=>'در انتظار تمدید']),
        'consume_renewal'=>$s('مصرف سهمیه در تمدید',['no'=>'بدون مصرف جدید','yes'=>'مصرف جدید']), 'notes'=>$t('یادداشت تمدید'),
    ]],
    'orders'=>['title'=>'پیش‌نویس خرید بسته','module'=>'finance','fields'=>[
        'store_id'=>$store,'package_name'=>['label'=>'نام بسته پیشنهادی','type'=>'text','rules'=>['required','string','max:120']], ...$money,
        'method'=>$s('روش پیشنهادی پرداخت',['wallet'=>'کیف پول','gateway'=>'درگاه آنلاین']), 'notes'=>$t('یادداشت سفارش'),
    ]],
    'payments'=>['title'=>'شبیه‌سازی نتیجه پرداخت','module'=>'finance','fields'=>[
        ...$money,'result'=>$s('نتیجه فرضی',['success'=>'موفق','failed'=>'ناموفق','pending'=>'در انتظار','mismatch'=>'موفق با مغایرت فعال‌سازی']),
        'reference'=>['label'=>'مرجع آزمایشی','type'=>'text','rules'=>['required','string','max:100']], 'notes'=>$t('روش رسیدگی پیشنهادی'),
    ]],
    'wallets'=>['title'=>'پیش‌نمایش کیف پول','module'=>'finance','fields'=>[
        'store_id'=>$store,'balance'=>$n('موجودی فرضی پیش از عملیات (تومان)'), 'amount'=>$n('مبلغ فرضی (تومان)'),
        'direction'=>$s('نوع عملیات فرضی',['credit'=>'افزایش موجودی','debit'=>'کاهش موجودی']), 'notes'=>$t('دلیل پیشنهادی تعدیل'),
    ]],
    'invoices'=>['title'=>'پیش‌نمایش فاکتور','module'=>'finance','fields'=>[
        'store_id'=>$store,...$money,'description'=>$t('شرح اقلام فاکتور'),
    ]],
    'refunds'=>['title'=>'طراحی بازپرداخت و مغایرت','module'=>'finance','fields'=>[
        'store_id'=>$store,'paid'=>$n('مبلغ پرداخت‌شده فرضی (تومان)'), 'refunded'=>$n('بازپرداخت قبلی فرضی (تومان)'), 'amount'=>$n('بازپرداخت پیشنهادی (تومان)'),
        'destination'=>$s('مقصد پیشنهادی',['wallet'=>'کیف پول','gateway'=>'درگاه']), 'notes'=>$t('علت مغایرت یا بازپرداخت'),
    ]],
    'financial-reports'=>['title'=>'پیش‌نمایش گزارش مالی','module'=>'finance','fields'=>[
        'starts_at'=>$d('از تاریخ (میلادی)'),'ends_at'=>$d('تا تاریخ (میلادی)'), 'gross'=>$n('فروش ناخالص فرضی (تومان)'), 'discount'=>$n('تخفیف فرضی (تومان)'), 'refunded'=>$n('بازپرداخت فرضی (تومان)'), 'notes'=>$t('شاخص‌ها و فیلترهای موردنیاز'),
    ]],
    'campaigns'=>['title'=>'طراحی تخفیف و کمپین','module'=>'marketing','fields'=>[
        'code'=>['label'=>'کد پیشنهادی','type'=>'text','rules'=>['required','string','max:80']],
        'discount_type'=>$s('نوع تخفیف',['percentage'=>'درصدی','fixed'=>'مبلغ ثابت']), 'value'=>$n('مقدار تخفیف'),'cap'=>$n('سقف تخفیف (تومان؛ صفر = بدون سقف)'),
        'minimum'=>$n('حداقل خرید (تومان)'),'sample_amount'=>$n('مبلغ خرید فرضی (تومان)'), 'usage_limit'=>$n('سقف کل مصرف؛ صفر = نامحدود',1000000), 'per_store'=>$n('سقف هر فروشگاه؛ صفر = نامحدود',1000000),
        'starts_at'=>$d('شروع (میلادی)'),'ends_at'=>$d('پایان (میلادی)'),
        'first_only'=>$s('اولین خرید',['no'=>'بدون محدودیت','yes'=>'فقط خرید اول']), 'audience'=>$t('فروشگاه‌ها و بسته‌های مشمول'),
    ]],
    'advertising'=>['title'=>'طراحی تبلیغات و جایگاه‌ها','module'=>'marketing','fields'=>[
        'store_id'=>$store,'kind'=>$s('نوع خدمت',['featured'=>'آگهی ویژه','bump'=>'نردبان','top'=>'ابتدای نتایج','banner'=>'بنر','store'=>'فروشگاه منتخب','category'=>'نمایش در دسته']),
        'price'=>$n('تعرفه پیشنهادی (تومان)'),'duration'=>$n('مدت (روز)',3650),'priority'=>$n('اولویت پیشنهادی',10000),
        'starts_at'=>$d('شروع (میلادی)'),'ends_at'=>$d('پایان (میلادی)'), 'placement'=>$t('محل نمایش و دسته مجاز'),'notes'=>$t('شرایط و دلیل تخصیص'),
    ]],
    'reviews'=>['title'=>'پیش‌نمایش بررسی نظرات','module'=>'reputation','fields'=>[
        'store_id'=>$store,'rating'=>['label'=>'امتیاز نمونه از ۱ تا ۵','type'=>'number','rules'=>['required','integer','between:1,5']],
        'body'=>$t('متن نظر نمونه'),'decision'=>$s('تصمیم پیشنهادی',['pending'=>'در انتظار','published'=>'انتشار','rejected'=>'رد','flagged'=>'مشکوک / گزارش‌شده']),
        'criteria'=>$t('امتیازهای جزئی و معیارهای ارزیابی'),'notes'=>$t('دلیل تصمیم'),
    ]],
    'grades'=>['title'=>'طراحی درجات اعتبار','module'=>'reputation','fields'=>[
        'minimum_rating'=>['label'=>'حداقل امتیاز از ۰ تا ۵','type'=>'number','step'=>'0.1','rules'=>['required','numeric','between:0,5']],
        'minimum_reviews'=>$n('حداقل نظرات معتبر',1000000),'minimum_age'=>$n('حداقل سابقه (روز)',36500),'conditions'=>$t('سایر شرایط ارتقا و کاهش درجه'),
    ]],
    'badges'=>['title'=>'طراحی نشان‌های تخصصی','module'=>'reputation','fields'=>[
        'color'=>['label'=>'رنگ نشان','type'=>'color','rules'=>['required','regex:/^#[0-9a-fA-F]{6}$/']], 'duration'=>$n('اعتبار نشان (روز)',3650),'criteria'=>$t('شرایط اعطا'),'notes'=>$t('شرایط اصلاح دستی و لغو'),
    ]],
    'ranking'=>['title'=>'طراحی رتبه‌بندی طبیعی','module'=>'reputation','fields'=>[
        'rating_weight'=>$n('وزن امتیاز کاربران',100),'reviews_weight'=>$n('وزن نظرات معتبر',100),'quality_weight'=>$n('وزن کیفیت آگهی',100),'response_weight'=>$n('وزن پاسخ‌گویی',100),'freshness_weight'=>$n('وزن تازگی',100),'notes'=>$t('قواعد تخلف و شرایط محاسبه'),
    ]],
    'reputation-reports'=>['title'=>'طراحی گزارش‌های اعتبار','module'=>'reputation','fields'=>[
        'starts_at'=>$d('از تاریخ (میلادی)'),'ends_at'=>$d('تا تاریخ (میلادی)'), 'city'=>$t('شهر و دسته موردنظر'),'indicators'=>$t('شاخص‌ها: روند امتیاز، درجات، نشان‌ها، تخلفات و افت اعتبار'),
    ]],
    'access'=>['title'=>'طراحی مجوزهای تخصصی','module'=>'access-records','fields'=>[
        'role'=>$s('نقش پیشنهادی',['finance'=>'مدیر مالی','listings'=>'مدیر آگهی','marketing'=>'مدیر بازاریابی','reputation'=>'مدیر اعتبار']),
        'permissions'=>$t('عملیات مجاز پیشنهادی'),'restrictions'=>$t('محدودیت‌ها و تفکیک مسئولیت'),
    ]],
    'audit'=>['title'=>'طراحی سوابق و کنترل‌ها','module'=>'access-records','fields'=>[
        'events'=>$t('رویدادهای نیازمند ثبت سابقه'),'required_reason'=>$t('عملیات نیازمند ثبت دلیل'),'retention'=>$n('مدت نگهداری پیشنهادی (روز)',36500),'notes'=>$t('کنترل‌های پرداخت تکراری، سهمیه هم‌زمان و دسترسی'),
    ]],
    'notifications'=>['title'=>'طراحی اعلان‌ها و هشدارها','module'=>'notification-center','fields'=>[
        'event'=>$s('رویداد',['expiry'=>'انقضای بسته','renewal'=>'نزدیک‌شدن تمدید','review'=>'نظر جدید','grade'=>'تغییر درجه','badge'=>'نشان جدید','rating'=>'افت امتیاز']),
        'channel'=>$s('کانال پیشنهادی',['panel'=>'پنل','sms'=>'پیامک','email'=>'ایمیل']),
        'days'=>['label'=>'روزهای هشدار قبل از انقضا (مانند 7,3,1,0)','type'=>'text','rules'=>['nullable','regex:/^\d{1,3}(,\d{1,3})*$/','max:100']],
        'message'=>$t('متن نمونه پیام'),'notes'=>$t('شرایط ارسال و مخاطب'),
    ]],
];
