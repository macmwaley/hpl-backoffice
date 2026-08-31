<?php

namespace App\Livewire;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Product;
use App\Models\Quotation;
use App\Services\DocumentNumberService;
use App\Support\DiscountCalculator;
use App\Support\VatCalculator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

class QuotationForm extends Component
{
    use WithFileUploads;
    public ?Quotation $quotation=null; public ?string $clientId=null; public ?string $clientName=null; public ?string $careOf=null; public ?string $branchId=null;
    public string $quoteDate=''; public int $validityDays=7; public bool $isVatExempt=false; public ?string $terms=null; public array $lineItems=[]; public array $lineImages=[]; public array $originalSnapshot=[];

    public function mount(?Quotation $quotation=null): void
    {
        if($quotation){ Gate::authorize('update',$quotation); $this->quotation=$quotation; $this->clientId=$quotation->client_id; $this->clientName=$quotation->client->name; $this->careOf=$quotation->care_of; $this->branchId=$quotation->branch_id; $this->quoteDate=$quotation->quote_date->toDateString(); $this->validityDays=$quotation->validity_days; $this->isVatExempt=$quotation->is_vat_exempt; $this->terms=$quotation->terms;
            $this->lineItems=$quotation->lineItems->map(fn($l)=>['product_id'=>$l->product_id,'product_search'=>'','model'=>$l->model,'description'=>$l->description,'image_path'=>$l->image_path,'unit_price_incl_vat'=>(float)$l->unit_price_incl_vat,'discount_type'=>$l->discount_type,'discount_value'=>$l->discount_value!==null?(float)$l->discount_value:null,'quantity'=>$l->quantity])->all(); $this->originalSnapshot=$this->currentSnapshot(); return; }
        Gate::authorize('create',Quotation::class); $this->quoteDate=now()->toDateString(); $this->branchId=Auth::user()->branch_id; $this->terms=$this->defaultTerms(); $this->addLineItem(); $this->originalSnapshot=$this->currentSnapshot();
    }
    private function defaultTerms(): string { $v=$this->isVatExempt?'VAT Exempt — price excludes VAT':'Price Incl 16% VAT'; return "{$v}\nPayment: COD\nValidity - {$this->validityDays} days, subject to stock availability"; }
    public function addLineItem(): void { $this->lineItems[]=['product_id'=>null,'product_search'=>'','model'=>null,'description'=>'','image_path'=>null,'unit_price_incl_vat'=>0,'discount_type'=>null,'discount_value'=>null,'quantity'=>1]; }
    public function removeLineItem(int $i): void { unset($this->lineItems[$i],$this->lineImages[$i]); $this->lineItems=array_values($this->lineItems); $this->lineImages=array_values($this->lineImages); }
    public function removeLineImage(int $i): void { $this->lineImages[$i]=null; $this->lineItems[$i]['image_path']=null; }
    #[On('client-selected')] public function onClientSelected(string $id): void { $c=Client::findOrFail($id); $d=$this->terms===$this->defaultTerms(); $this->clientId=$c->id; $this->clientName=$c->name; $this->isVatExempt=$c->tax_exempt; if($d)$this->terms=$this->defaultTerms(); }
    public function productResultsFor(int $i): Collection { $s=trim($this->lineItems[$i]['product_search']??''); return $s===''?collect():Product::query()->where('active',true)->where('name','like',"%{$s}%")->orderBy('name')->limit(10)->get(); }
    public function selectProduct(int $i,string $id): void { $p=Product::findOrFail($id); $this->lineItems[$i]['product_id']=$p->id; $this->lineItems[$i]['model']=$p->model; $this->lineItems[$i]['description']=$p->name; $this->lineItems[$i]['unit_price_incl_vat']=(float)$p->unit_price; $this->lineItems[$i]['product_search']=''; }
    public function clearProduct(int $i): void { $this->lineItems[$i]['product_id']=null; }
    #[Computed] public function computedLineItems(): array { return collect($this->lineItems)->map(function($l){$p=$this->effectivePriceFor($l); return [...$l,'effective_unit_price_incl_vat'=>$p,...VatCalculator::forLine($p,(int)($l['quantity']?:0),$this->isVatExempt)];})->all(); }
    #[Computed] public function totals(): array { return VatCalculator::forDocument(collect($this->lineItems)->map(fn($l)=>['unit_price_incl_vat'=>$this->effectivePriceFor($l),'quantity'=>$l['quantity']])->all(),$this->isVatExempt); }
    private function effectivePriceFor(array $l): float { $t=($l['discount_type']??'')!==''?$l['discount_type']:null; $v=$t!==null&&($l['discount_value']??'')!==''?(float)$l['discount_value']:null; return DiscountCalculator::applyToUnitPrice((float)($l['unit_price_incl_vat']?:0),$t,$v); }
    private function currentSnapshot(): array { return ['clientId'=>$this->clientId,'careOf'=>$this->careOf,'branchId'=>$this->branchId,'quoteDate'=>$this->quoteDate,'validityDays'=>$this->validityDays,'isVatExempt'=>$this->isVatExempt,'terms'=>$this->terms,'lineItems'=>$this->lineItems]; }
    #[Computed] public function isDirty(): bool { return $this->currentSnapshot()!==$this->originalSnapshot||collect($this->lineImages)->filter()->isNotEmpty(); }
    #[Computed] public function branches(): Collection { return Branch::query()->orderBy('code')->get(); }

    public function save(): void
    {
        $editing=$this->quotation!==null; Gate::authorize($editing?'update':'create',$editing?$this->quotation:Quotation::class); $u=Auth::user();
        $this->validate(['clientId'=>['required','exists:clients,id'],'careOf'=>['nullable','string','max:255'],'branchId'=>[Rule::requiredIf($u->branch_id===null),'nullable','exists:branches,id'],'quoteDate'=>['required','date'],'validityDays'=>['required','integer','min:1'],'terms'=>['nullable','string'],'lineItems'=>['required','array','min:1'],'lineItems.*.description'=>['required','string'],'lineItems.*.unit_price_incl_vat'=>['required','numeric','min:0'],'lineItems.*.discount_type'=>['nullable',Rule::in(['','percentage','fixed'])],'lineItems.*.discount_value'=>['nullable','numeric','min:0',function(string $a,mixed $v,\Closure $f){if($v===null||$v==='')return;preg_match('/^lineItems\.(\d+)\.discount_value$/',$a,$m);if(($this->lineItems[(int)$m[1]]['discount_type']??null)==='percentage'&&(float)$v>100)$f('A percentage discount cannot exceed 100%.');}],'lineItems.*.quantity'=>['required','integer','min:1'],'lineImages.*'=>['nullable','image','mimes:jpg,jpeg,png,webp','max:3072']]);
        if($editing){$this->quotation->update(['client_id'=>$this->clientId,'care_of'=>$this->careOf,'quote_date'=>$this->quoteDate,'validity_days'=>$this->validityDays,'is_vat_exempt'=>$this->isVatExempt,'terms'=>$this->terms]);$q=$this->quotation;$q->lineItems()->delete();}
        else{$b=Branch::findOrFail($u->branch_id??$this->branchId);$q=Quotation::create(['doc_number'=>app(DocumentNumberService::class)->next($b,'QT'),'branch_id'=>$b->id,'client_id'=>$this->clientId,'care_of'=>$this->careOf,'created_by'=>$u->id,'validity_days'=>$this->validityDays,'quote_date'=>$this->quoteDate,'is_vat_exempt'=>$this->isVatExempt,'terms'=>$this->terms,'status'=>'draft']);}
        foreach($this->lineItems as $i=>$l){$t=($l['discount_type']??'')!==''?$l['discount_type']:null;$img=$l['image_path']??null;if(!empty($this->lineImages[$i]))$img=$this->lineImages[$i]->store('quote-images','public');$q->lineItems()->create(['product_id'=>$l['product_id']??null,'item_no'=>$i+1,'model'=>$l['model']?:null,'description'=>$l['description'],'image_path'=>$img,'unit_price_incl_vat'=>$l['unit_price_incl_vat'],'discount_type'=>$t,'discount_value'=>$t!==null&&$l['discount_value']!==''?$l['discount_value']:null,'quantity'=>$l['quantity']]);}
        session()->flash('success',"Quotation {$q->doc_number} saved successfully."); $this->redirect(route('quotations.show',$q),navigate:true);
    }
    public function render(){return view('livewire.quotation-form');}
}
