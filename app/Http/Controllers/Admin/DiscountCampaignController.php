<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class DiscountCampaignController extends Controller {
    public function index(): View { return view('admin.marketing.campaigns', ['campaigns' => DB::table('discount_campaigns')->latest()->paginate(25)]); }
    public function store(Request $request): RedirectResponse {
        $data = $request->validate(['code'=>['required','string','max:80','alpha_dash','unique:discount_campaigns,code'],'title'=>['required','string','max:160'],'discount_type'=>['required','in:percentage,fixed'],'value'=>['required','integer','min:1'],'max_discount_toman'=>['nullable','integer','min:1'],'minimum_order_toman'=>['required','integer','min:0'],'starts_at'=>['required','date'],'ends_at'=>['required','date','after:starts_at'],'usage_limit'=>['nullable','integer','min:1'],'per_store_limit'=>['nullable','integer','min:1']]);
        if ($data['discount_type'] === 'percentage' && $data['value'] > 100) return back()->withErrors(['value'=>'درصد تخفیف نمی‌تواند بیشتر از ۱۰۰ باشد.'])->withInput();
        DB::table('discount_campaigns')->insert($data + ['used_count'=>0,'first_purchase_only'=>$request->boolean('first_purchase_only'),'is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        return to_route('admin.marketing.campaigns.index')->with('status','کمپین تخفیف ثبت شد.');
    }
    public function toggle(int $campaign): RedirectResponse { DB::table('discount_campaigns')->where('id',$campaign)->update(['is_active'=>DB::raw('NOT is_active'),'updated_at'=>now()]); return back()->with('status','وضعیت کمپین تغییر کرد.'); }
}
