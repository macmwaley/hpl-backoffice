<?php

namespace App\Http\Controllers;

use App\Models\AuditLog; use App\Models\Branch; use App\Models\ProformaInvoice; use App\Models\Quotation; use App\Services\DocumentNumberService; use App\Support\DiscountCalculator; use App\Support\VatCalculator;
use Barryvdh\DomPDF\Facade\Pdf; use Barryvdh\DomPDF\PDF as DomPdf; use Illuminate\Http\RedirectResponse; use Illuminate\Http\Request; use Illuminate\Http\Response; use Illuminate\Support\Facades\DB; use Illuminate\View\View;

class QuotationController extends Controller
{
 public function index():View{return view('quotations.index');}
 public function show(Quotation $quotation):View{$this->authorize('view',$quotation);return view('quotations.show',compact('quotation'));}
 public function send(Quotation $quotation):Response{$this->ensureStatus($quotation,'draft');$this->authorize('send',$quotation);$this->transition($quotation,'sent');return $this->renderPdf($quotation)->download("{$quotation->doc_number}.pdf");}
 public function pdf(Quotation $quotation):Response{$this->authorize('view',$quotation);return $this->renderPdf($quotation)->stream("{$quotation->doc_number}.pdf");}
 private function renderPdf(Quotation $quotation):DomPdf
 {
  $lines=$quotation->lineItems->map(function($line)use($quotation){$p=DiscountCalculator::applyToUnitPrice((float)$line->unit_price_incl_vat,$line->discount_type,$line->discount_value!==null?(float)$line->discount_value:null);return ['model'=>$line->model,'description'=>$line->description,'image_path'=>$line->image_path,'quantity'=>$line->quantity,'unit_price_incl_vat'=>$p,'discount_type'=>$line->discount_type,'discount_value'=>$line->discount_value!==null?(float)$line->discount_value:null,...VatCalculator::forLine($p,$line->quantity,$quotation->is_vat_exempt)];});
  $totals=VatCalculator::forDocument($quotation->lineItems->map(fn($l)=>['unit_price_incl_vat'=>DiscountCalculator::applyToUnitPrice((float)$l->unit_price_incl_vat,$l->discount_type,$l->discount_value!==null?(float)$l->discount_value:null),'quantity'=>$l->quantity])->all(),$quotation->is_vat_exempt);
  $branches=Branch::query()->orderBy('code')->get(); $showImages=$lines->contains(fn($l)=>!empty($l['image_path'])); return Pdf::loadView('pdf.quotation',compact('quotation','lines','totals','branches','showImages'));
 }
 public function accept(Quotation $q):RedirectResponse{$this->ensureStatus($q,'sent');$this->authorize('accept',$q);$this->transition($q,'accepted');return back();}
 public function reject(Quotation $q):RedirectResponse{$this->ensureStatus($q,'sent');$this->authorize('reject',$q);$this->transition($q,'rejected');return back();}
 public function void(Request $r,Quotation $q):RedirectResponse{$this->ensureNotTerminal($q);$this->authorize('void',$q);$v=$r->validate(['reason'=>['required','string']]);$this->transition($q,'voided',['voided_reason'=>$v['reason']]);return back();}
 public function convert(Quotation $quotation):RedirectResponse
 {
  $this->ensureStatus($quotation,'accepted');$this->authorize('convert',[ProformaInvoice::class,$quotation]);
  $pf=DB::transaction(function()use($quotation){$d=now();$pf=ProformaInvoice::create(['doc_number'=>app(DocumentNumberService::class)->next($quotation->branch,'PF'),'quotation_id'=>$quotation->id,'branch_id'=>$quotation->branch_id,'client_id'=>$quotation->client_id,'care_of'=>$quotation->care_of,'created_by'=>auth()->id(),'invoice_date'=>$d->toDateString(),'validity_days'=>$quotation->validity_days,'expiration_date'=>$d->copy()->addDays($quotation->validity_days)->toDateString(),'is_vat_exempt'=>$quotation->is_vat_exempt,'terms'=>$quotation->terms,'status'=>'draft']);foreach($quotation->lineItems as $l)$pf->lineItems()->create(['product_id'=>$l->product_id,'item_no'=>$l->item_no,'model'=>$l->model,'description'=>$l->description,'image_path'=>$l->image_path,'unit_price_incl_vat'=>$l->unit_price_incl_vat,'discount_type'=>$l->discount_type,'discount_value'=>$l->discount_value,'quantity'=>$l->quantity]);$this->transition($quotation,'converted');return $pf;});
  AuditLog::create(['user_id'=>auth()->id(),'action'=>'created','document_type'=>'proforma_invoice','document_id'=>$pf->id,'meta'=>['source_quotation_id'=>$quotation->id]]);return redirect()->route('quotations.show',$quotation);
 }
 private function ensureStatus(Quotation $q,string $s):void{abort_if($q->status!==$s,403,"This action requires status '{$s}' (currently '{$q->status}').");}
 private function ensureNotTerminal(Quotation $q):void{abort_if(in_array($q->status,Quotation::TERMINAL_STATUSES,true),403,'This quotation is already in a terminal status. Use DocumentReopenService, not this endpoint.');}
 private function transition(Quotation $q,string $s,array $extra=[]):void{$old=$q->status;$q->update(['status'=>$s,...$extra]);AuditLog::create(['user_id'=>auth()->id(),'action'=>$s==='voided'?'voided':'status_changed','document_type'=>'quotation','document_id'=>$q->id,'meta'=>array_filter(['from'=>$old,'to'=>$s,'reason'=>$extra['voided_reason']??null])]);}
}
