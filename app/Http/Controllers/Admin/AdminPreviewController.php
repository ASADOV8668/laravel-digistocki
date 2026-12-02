<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Services\AdminPriorityModules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class AdminPreviewController extends Controller
{
    private function definition(Request $request, string $section): array
    {
        $definition = config('admin-preview.'.$section);
        abort_unless(is_array($definition),404);
        abort_unless(app(AdminPriorityModules::class)->allows($request->user(),$definition['module']),403);
        return $definition;
    }
    public function index(Request $request, string $section)
    {
        $definition=$this->definition($request,$section);
        $rows=DB::table('admin_preview_drafts')->where('section',$section)->orderByDesc('id')->paginate(20);
        $stores=DB::table('seller_stores')->orderBy('name')->get(['id','name']);
        $record=null; $payload=[];
        if ($request->filled('edit')) {
            $request->validate(['edit'=>'integer']);
            $record=DB::table('admin_preview_drafts')->where('section',$section)->find($request->integer('edit'));
            abort_unless($record,404); $payload=json_decode($record->payload,true);
        }
        $revisions=$record ? DB::table('admin_preview_revisions')->where('draft_id',$record->id)->orderByDesc('version')->get() : collect();
        return view('admin.preview.index',compact('definition','section','rows','stores','record','payload','revisions'));
    }
    public function save(Request $request,string $section)
    {
        $definition=$this->definition($request,$section);
        $rules=['title'=>'required|string|max:160','reason'=>'required|string|min:5|max:1000','id'=>'nullable|integer','version'=>'nullable|integer|min:1'];
        foreach($definition['fields'] as $name=>$field) $rules['data.'.$name]=$field['rules'];
        if(isset($definition['fields']['ends_at'])) $rules['data.ends_at'][]='after_or_equal:data.starts_at';
        if($section==='packages') $rules['data.sale_price'][]='lte:data.price';
        if($section==='campaigns' && $request->input('data.discount_type')==='percentage') $rules['data.value'][]='max:100';
        $v=$request->validate($rules);
        $data=array_intersect_key($v['data'] ?? [],$definition['fields']);
        DB::transaction(function() use($v,$data,$section){
            $row=isset($v['id']) ? DB::table('admin_preview_drafts')->where('section',$section)->where('id',$v['id'])->lockForUpdate()->first() : null;
            abort_if(isset($v['id']) && !$row,404);
            abort_if($row && $row->version !== (int)($v['version'] ?? 0),409,'پیش‌نویس تغییر کرده است؛ صفحه را تازه کنید.');
            $version=($row->version ?? 0)+1;
            $values=['title'=>$v['title'],'payload'=>json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'version'=>$version,'updated_at'=>now()];
            if($row){ $id=$row->id; DB::table('admin_preview_drafts')->where('id',$id)->update($values); }
            else $id=DB::table('admin_preview_drafts')->insertGetId($values+['reference'=>(string)Str::uuid(),'section'=>$section,'created_by'=>auth()->id(),'created_at'=>now()]);
            DB::table('admin_preview_revisions')->insert(['draft_id'=>$id,'version'=>$version,'title'=>$v['title'],'payload'=>$values['payload'],'actor_id'=>auth()->id(),'reason'=>$v['reason'],'created_at'=>now()]);
        });
        return to_route('admin.preview.index',$section)->with('status','پیش‌نویس ذخیره شد؛ هیچ تغییری در حساب فروشگاه یا سایت اعمال نشد.');
    }
}
