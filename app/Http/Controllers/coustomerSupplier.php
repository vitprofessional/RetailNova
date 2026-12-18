<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Http\Requests\SaveCustomerRequest;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\SaleProduct;
use App\Models\PurchaseInvoice;
use App\Models\InvoiceItem;
use App\Models\ReturnSaleItem;
use App\Models\SaleReturn;
use App\Models\PurchaseProduct;
use App\Models\PurchaseReturn;
use App\Models\ReturnPurchaseItem;
use App\Models\ProductStock;
use Alert;

class coustomerSupplier extends Controller
{
    use \App\Http\Controllers\Concerns\AuthorizesFullDelete;

    // add coustomer
    public function addCustomer(Request $request){
        $workflow=app(\App\Services\PurchaseWorkflow::class);
        $data = $workflow->scoped(Customer::query())->orderBy('id','DESC')->get();
        $trashed = $workflow->scoped(Customer::onlyTrashed())->orderBy('id','DESC')->get();
        $openingTotal = $workflow->scoped(Customer::query())->sum('openingBalance');
        $businesses = \App\Models\BusinessSetup::when(!$workflow->platform(),fn($q)=>$q->whereKey(auth('admin')->user()->businessId))->orderBy('id','asc')->get();
        $directory = app(\App\Support\MobileView::class)->isMobile() ? null : $this->customerDirectory($request);

        return view('customer&supplier.addCustomer',[
            'listItem'=>$data,
            'trashedList' => $trashed,
            'openingTotal' => $openingTotal,
            'businesses' => $businesses,
            'directory' => $directory,
        ]);
    }

    /**
     * Desktop customer directory: what each customer owes, their last and total
     * purchases, filters (with due / overdue / settled), sorting and the summary tiles.
     */
    private function customerDirectory(Request $request): array
    {
        $workflow = app(\App\Services\PurchaseWorkflow::class);
        $dues = \App\Services\CustomerDues::class;
        $due = $dues::dueSql();
        $oldest = $dues::oldestUnpaidAtSql();
        $since = $dues::overdueSince();
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => in_array($request->query('status'), ['with_due', 'overdue', 'settled'], true) ? $request->query('status') : 'all',
            'sort' => in_array($request->query('sort'), ['due', 'name', 'recent', 'purchases'], true) ? $request->query('sort') : 'due',
        ];

        $base = fn () => $workflow->scoped(Customer::query());
        $search = function ($query) use ($filters) {
            if ($filters['q'] !== '') {
                $term = '%'.addcslashes($filters['q'], '%_\\').'%';
                $query->where(fn ($q) => $q->where('customers.name', 'like', $term)->orWhere('customers.mobile', 'like', $term)
                    ->orWhere('customers.mail', 'like', $term)->orWhere('customers.area', 'like', $term)->orWhere('customers.city', 'like', $term));
            }
            return $query;
        };
        $status = function ($query, string $status) use ($due, $oldest, $since) {
            return match ($status) {
                'with_due' => $query->whereRaw($due.' > 0.004'),
                'overdue' => $query->whereRaw($due.' > 0.004')->whereRaw($oldest.' < ?', [$since]),
                'settled' => $query->whereRaw($due.' <= 0.004'),
                default => $query,
            };
        };

        $rows = $status($search($base()), $filters['status'])
            ->select('customers.*')
            ->selectRaw($due.' AS amount_due')
            ->selectRaw($dues::totalPurchasesSql().' AS total_purchases')
            ->selectRaw($dues::lastSaleAtSql().' AS last_sale_at')
            ->selectRaw($dues::lastSaleAmountSql().' AS last_sale_amount')
            ->selectRaw($oldest.' AS oldest_unpaid_at');
        match ($filters['sort']) {
            'name' => $rows->orderBy('customers.name'),
            'recent' => $rows->orderByRaw($dues::lastSaleAtSql().' IS NULL')->orderByDesc('last_sale_at'),
            'purchases' => $rows->orderByDesc('total_purchases'),
            default => $rows->orderByDesc('amount_due')->orderByDesc('customers.id'),
        };
        $rows = $rows->paginate(20)->withQueryString();

        $counts = [];
        foreach (['all', 'with_due', 'overdue', 'settled'] as $key) {
            $counts[$key] = $status($search($base()), $key)->count();
        }
        $totals = $base()->toBase()->selectRaw(
            'COALESCE(SUM(CASE WHEN '.$due.' > 0 THEN '.$due.' ELSE 0 END), 0) AS receivable, '
            .'COALESCE(SUM(CASE WHEN '.$due.' > 0.004 THEN 1 ELSE 0 END), 0) AS owing, '
            .'COALESCE(SUM(CASE WHEN '.$due.' > 0.004 AND '.$oldest.' < ? THEN '.$due.' ELSE 0 END), 0) AS overdue_amount, '
            .'COALESCE(SUM(CASE WHEN '.$due.' > 0.004 AND '.$oldest.' < ? THEN 1 ELSE 0 END), 0) AS overdue_people, '
            .'COUNT(*) AS people', [$since, $since]
        )->first();
        $monthStart = \Illuminate\Support\Carbon::now()->startOfMonth();
        $collected = \Illuminate\Support\Facades\Schema::hasTable('customer_payments')
            ? (float) $workflow->scoped(\App\Models\CustomerPayment::query())->where('paid_at', '>=', $monthStart->toDateString())->sum('amount')
            : 0.0;

        return [
            'rows' => $rows,
            'filters' => $filters,
            'counts' => $counts,
            'summary' => [
                'people' => (int) ($totals->people ?? 0),
                'receivable' => (float) ($totals->receivable ?? 0),
                'owing' => (int) ($totals->owing ?? 0),
                'overdue_amount' => (float) ($totals->overdue_amount ?? 0),
                'overdue_people' => (int) ($totals->overdue_people ?? 0),
                'collected_month' => $collected,
                'new_month' => $base()->where('customers.created_at', '>=', $monthStart)->count(),
            ],
            'overdueDays' => $dues::OVERDUE_DAYS,
        ];
    }

    /** "Receive payment": money a customer pays against what they owe. */
    public function receiveCustomerPayment(Request $request, int $id)
    {
        $customer = app(\App\Services\PurchaseWorkflow::class)->scoped(Customer::query())->findOrFail($id);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'payment_method' => ['required', Rule::in(\App\Models\CustomerPayment::METHODS)],
            'paid_at' => ['nullable', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $payment = app(\App\Services\CustomerDues::class)->receive(
            $customer, (float) $data['amount'], $data['payment_method'], $data['paid_at'] ?? null, $data['note'] ?? null, auth('admin')->user()
        );

        Alert::success(__('customers.payment_received'), __('customers.payment_received_text', [
            'amount' => \App\Support\Currency::format((float) $payment->amount), 'name' => $customer->name,
        ]));

        return redirect()->to($request->input('return_to') && str_starts_with((string) $request->input('return_to'), url('/'))
            ? (string) $request->input('return_to')
            : route('contact.ledger', ['type' => 'customer', 'id' => $customer->id]));
    }

    //save custmer
    public function saveCustomer(SaveCustomerRequest $req){
        $workflow=app(\App\Services\PurchaseWorkflow::class);
        $data = $req->profileId ? $workflow->scoped(Customer::withoutGlobalScopes())->findOrFail($req->profileId) : new Customer();
        $requestedBusinessId=$req->input('businessId');
        if($req->profileId && ($requestedBusinessId===null || $requestedBusinessId==='')) {$requestedBusinessId=$data->businessId;}
        $businessId=$workflow->resolveBusinessId($requestedBusinessId);
        abort_if($req->profileId && (int)$data->businessId !== $businessId,403,'Customers cannot be moved between businesses through edit.');

        // The walk-in customer keeps its stored name (the form shows the translated one).
        if(!$data->isWalkIn()){
            $data->name      = trim($req->fullName);
        }
        $data->openingBalance= (int)$req->openingBalance;
        $data->mail          = filled($req->mail) ? strtolower(trim((string)$req->mail)) : null;
        $data->mobile        = filled($req->mobile) ? trim((string)$req->mobile) : null;
        $data->country       = trim((string)$req->country);
        $data->state         = trim((string)$req->state);
        $data->city          = trim((string)$req->city);
        $data->area          = trim((string)$req->area);

        $data->businessId=$businessId;

        $oldImage = $data->image;
        $newImage = null;
        if ($req->hasFile('image')) {
            $newImage = app(\App\Support\BusinessUploads::class)->store($req->file('image'), (int) $businessId, 'customers');
            $data->image = $newImage;
        } elseif ($req->boolean('remove_image')) {
            $data->image = null;
        }

        if($data->save()):
            if ($oldImage && $oldImage !== $data->image) {
                app(\App\Support\BusinessUploads::class)->delete($oldImage);
            }
            $message = $req->profileId ? __('common.customer_updated') : __('common.customer_created');
            Alert::success(__('common.notification_success'), $message);
            return redirect(route('addCustomer'));
        else:
            if ($newImage) app(\App\Support\BusinessUploads::class)->delete($newImage);
            Alert::error(__('common.notification_failed'),__('common.notification_customer_profile_save_failed'));
            return back();
        endif;
    }

    //edit customer
     public function editCustomer($id){
        $data = app(\App\Services\PurchaseWorkflow::class)->scoped(Customer::withoutGlobalScopes())->findOrFail($id);
        return view('customer&supplier.addCustomer',['profile'=>$data,'businesses'=>\App\Models\BusinessSetup::whereKey($data->businessId)->get()]);
    }

    //delete customer
    public function delCustomer($id, Request $request){
        $this->authorizeFullDelete($request);
        $data = Customer::withTrashed()->find($id);
        if(!$data){
            Alert::error(__('common.notification_failed'),__('common.notification_customer_not_found'));
            return back();
        }

        $deleteType = $request->input('deleteType', 'profileOnly');

        DB::beginTransaction();
        try{
            if($deleteType === 'fullDelete'){
                // Delete all related data (cascade delete)
                $this->cascadeDeleteCustomer($id);
                // finally delete customer record permanently
                $data->forceDelete();
                Alert::success(__('common.notification_deleted'),__('common.notification_customer_profile_and_all_related_records_deleted_successfully'));
            } else {
                // Delete only the profile (soft delete or just remove profile data)
                $data->delete(); // This will soft delete
                Alert::success(__('common.notification_deleted'),__('common.notification_customer_profile_deleted_successfully_related_transactions_are_preserved'));
            }
            DB::commit();
        }catch(\Throwable $e){
            DB::rollBack();
            Alert::error(__('common.notification_failed'),__('common.notification_failed_to_delete_customer').$e->getMessage());
        }
        return back();
    }

    // bulk delete customers
    public function bulkDeleteCustomer(Request $req){
        $this->authorizeFullDelete($req);
        $ids = $req->input('selected', []);
        if(!is_array($ids) || count($ids) === 0){
            Alert::error(__('common.notification_no_selection'),__('common.notification_no_customers_selected_for_deletion'));
            return back();
        }

        $deleteType = $req->input('deleteType', 'profileOnly');
        $clean = array_filter(array_map('intval', $ids));
        
        DB::beginTransaction();
        try{
            foreach($clean as $cid){
                $cust = Customer::withTrashed()->find($cid);
                if(!$cust) continue;
                
                if($deleteType === 'fullDelete'){
                    // Delete all related data (cascade delete)
                    $this->cascadeDeleteCustomer($cid);
                    $cust->forceDelete();
                } else {
                    // Delete only the profile (soft delete)
                    $cust->delete();
                }
            }
            DB::commit();
            
            if($deleteType === 'fullDelete'){
                Alert::success(__('common.notification_deleted'),__('common.notification_selected_customers_and_all_related_records_deleted_successfully'));
            } else {
                Alert::success(__('common.notification_deleted'),__('common.notification_selected_customer_profiles_deleted_related_transactions_are_preserved'));
            }
        }catch(\Throwable $e){
            DB::rollBack();
            Alert::error(__('common.notification_failed'),__('common.notification_failed_to_delete_selected_customers').$e->getMessage());
        }
        return back();
    }

     // submit customer by ajax
    public function createCustomer(Request $req){
        $workflow=app(\App\Services\PurchaseWorkflow::class);
        if($workflow->platform() && !$req->filled('businessId')){
            throw \Illuminate\Validation\ValidationException::withMessages([
                'businessId' => __('purchases.business_required'),
            ]);
        }
        $payload = [
            'fullName'       => trim((string)$req->fullName),
            'mail'           => strtolower(trim((string)$req->mail)),
            'mobile'         => trim((string)$req->mobile),
            'country'        => trim((string)$req->country),
            'state'          => trim((string)$req->state),
            'city'           => trim((string)$req->city),
            'area'           => trim((string)$req->area),
            'openingBalance' => (int)($req->openingBalance ?? 0),
        ];

        $validator = Validator::make($payload, [
            'fullName'       => ['required','string','min:2','max:150'],
            'mail'           => ['nullable','email','max:190', function($attr,$value,$fail){
                                    if(!empty($value)){
                                        $exists = Customer::withTrashed()
                                            ->where('mail',$value)
                                            ->whereNull('deleted_at')
                                            ->exists();
                                        if($exists) $fail(__('common.email_taken'));
                                    }
                                }],
            'mobile'         => ['nullable','string','min:6','max:25', function($attr,$value,$fail){
                                    if(!empty($value)){
                                        $exists = Customer::withTrashed()
                                            ->where('mobile',$value)
                                            ->whereNull('deleted_at')
                                            ->exists();
                                        if($exists) $fail('The mobile has already been taken.');
                                    }
                                }],
            'country'        => ['nullable','string','max:100'],
            'state'          => ['nullable','string','max:100'],
            'city'           => ['nullable','string','max:100'],
            'area'           => ['nullable','string','max:150'],
            'openingBalance' => ['integer'],
        ]);

        if($validator->fails()){
            return [
                'data'    => '',
                'message' => __('common.api_validation_failed') . implode(', ', $validator->errors()->all()),
                'errors'  => $validator->errors()->toArray(),
            ];
        }

        $actor=auth('admin')->user();
        abort_unless($actor,401);
        $businessId=$workflow->resolveBusinessId($req->input('businessId'));
        $data = new Customer();
        $data->businessId=$businessId;
        $data->name            = $payload['fullName'];
        $data->mail            = !empty($payload['mail']) ? $payload['mail'] : null;
        $data->mobile          = !empty($payload['mobile']) ? $payload['mobile'] : null;
        $data->country         = !empty($payload['country']) ? $payload['country'] : null;
        $data->state           = !empty($payload['state']) ? $payload['state'] : null;
        $data->city            = !empty($payload['city']) ? $payload['city'] : null;
        $data->area            = !empty($payload['area']) ? $payload['area'] : null;
        $data->openingBalance  = $payload['openingBalance'];

        try{
            $saved = $data->save();
        }catch(\Throwable $e){
            return [
                'data'    => '',
                'message' => __('common.api_error_failed_to_create_customer'),
            ];
        }

        $option = '';
        if($saved){
            $getData = $workflow->scoped(Customer::query())->orderBy('id','DESC')->get();
            foreach($getData as $d){
                $option .= '<option value="'.$d->id.'">'.e($d->name).'</option>';
            }
            return [
                'data'   => $option,
                'message'=>__('common.api_success_customer_created_successfully')
            ];
        }
        return [
            'data'=> '',
            'message'=>__('common.api_error_failed_to_create_customer')
        ];
    }

    // restore soft-deleted customer
    public function restoreCustomer($id)
    {
        $cust = Customer::onlyTrashed()->find($id);
        if(!$cust){
            Alert::error(__('common.notification_failed'),__('common.notification_customer_not_found_or_not_deleted'));
            return back();
        }
        $cust->restore();
        Alert::success(__('common.notification_success'),__('common.notification_customer_restored_successfully'));
        return back();
    }

    // add supplier
    public function addSupplier(Request $request){
        $workflow=app(\App\Services\PurchaseWorkflow::class);
        // Only the business scope is swapped for $workflow->scoped(); deleted suppliers stay out of the list.
        $data = $workflow->scoped(Supplier::withoutGlobalScope('business'))->orderBy('id','DESC')->get();
        $trashed = $workflow->scoped(Supplier::withoutGlobalScope('business')->onlyTrashed())->orderBy('id','DESC')->get();
        $openingTotal = $workflow->scoped(Supplier::withoutGlobalScope('business'))->sum('openingBalance');
        $businesses = \App\Models\BusinessSetup::when(!$workflow->platform(),fn($q)=>$q->whereKey($workflow->resolveBusinessId()))->orderBy('id','asc')->get();
        return view('customer&supplier.addSupplier',[
            'listItem'=>$data,
            'trashedList' => $trashed,
            'openingTotal' => $openingTotal,
            'businesses' => $businesses,
            'directory' => app(\App\Support\MobileView::class)->isMobile() ? null : $this->supplierDirectory($request),
        ]);
    }

    /** Desktop supplier list: what each supplier is owed, with filters, sorting and page totals. */
    private function supplierDirectory(Request $request): array
    {
        $workflow = app(\App\Services\PurchaseWorkflow::class);
        $dues = \App\Services\SupplierDues::class;
        $due = $dues::dueSql();
        $oldest = $dues::oldestUnpaidAtSql();
        $since = $dues::overdueSince();
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => in_array($request->query('status'), ['with_due', 'overdue', 'settled'], true) ? $request->query('status') : 'all',
            'sort' => in_array($request->query('sort'), ['due', 'name', 'recent', 'purchases'], true) ? $request->query('sort') : 'due',
        ];
        $base = fn () => $workflow->scoped(Supplier::query());
        $search = function ($query) use ($filters) {
            if ($filters['q'] !== '') {
                $term = '%'.addcslashes($filters['q'], '%_\\').'%';
                $query->where(fn ($q) => $q->where('suppliers.name', 'like', $term)->orWhere('suppliers.mobile', 'like', $term)
                    ->orWhere('suppliers.mail', 'like', $term)->orWhere('suppliers.area', 'like', $term)->orWhere('suppliers.city', 'like', $term));
            }
            return $query;
        };
        $status = fn ($query, string $key) => match ($key) {
            'with_due' => $query->whereRaw($due.' > 0.004'),
            'overdue' => $query->whereRaw($due.' > 0.004')->whereRaw($oldest.' < ?', [$since]),
            'settled' => $query->whereRaw($due.' <= 0.004'),
            default => $query,
        };
        $rows = $status($search($base()), $filters['status'])
            ->select('suppliers.*')
            ->selectRaw($due.' AS amount_due')
            ->selectRaw($dues::totalPurchasesSql().' AS total_purchases')
            ->selectRaw($dues::lastPurchaseAtSql().' AS last_purchase_at')
            ->selectRaw($dues::lastPurchaseAmountSql().' AS last_purchase_amount')
            ->selectRaw($oldest.' AS oldest_unpaid_at');
        match ($filters['sort']) {
            'name' => $rows->orderBy('suppliers.name'),
            'recent' => $rows->orderByRaw($dues::lastPurchaseAtSql().' IS NULL')->orderByDesc('last_purchase_at'),
            'purchases' => $rows->orderByDesc('total_purchases'),
            default => $rows->orderByDesc('amount_due')->orderByDesc('suppliers.id'),
        };
        $rows = $rows->paginate(20)->withQueryString();
        $counts = [];
        foreach (['all', 'with_due', 'overdue', 'settled'] as $key) {
            $counts[$key] = $status($search($base()), $key)->count();
        }
        $totals = $base()->toBase()->selectRaw(
            'COALESCE(SUM(CASE WHEN '.$due.' > 0 THEN '.$due.' ELSE 0 END), 0) AS payable, '
            .'COALESCE(SUM(CASE WHEN '.$due.' > 0.004 THEN 1 ELSE 0 END), 0) AS owed, '
            .'COALESCE(SUM(CASE WHEN '.$due.' > 0.004 AND '.$oldest.' < ? THEN '.$due.' ELSE 0 END), 0) AS overdue_amount, '
            .'COALESCE(SUM(CASE WHEN '.$due.' > 0.004 AND '.$oldest.' < ? THEN 1 ELSE 0 END), 0) AS overdue_people, '
            .'COUNT(*) AS people', [$since, $since]
        )->first();
        $monthStart = \Illuminate\Support\Carbon::now()->startOfMonth();
        $paidMonth = \Illuminate\Support\Facades\Schema::hasTable('supplier_payments')
            ? (float) $workflow->scoped(\App\Models\SupplierPayment::query())->where('paid_at', '>=', $monthStart->toDateString())->sum('amount')
            : 0.0;

        return [
            'rows' => $rows,
            'filters' => $filters,
            'counts' => $counts,
            'summary' => [
                'people' => (int) ($totals->people ?? 0),
                'payable' => (float) ($totals->payable ?? 0),
                'owed' => (int) ($totals->owed ?? 0),
                'overdue_amount' => (float) ($totals->overdue_amount ?? 0),
                'overdue_people' => (int) ($totals->overdue_people ?? 0),
                'paid_month' => $paidMonth,
                'new_month' => $base()->where('suppliers.created_at', '>=', $monthStart)->count(),
            ],
            'overdueDays' => $dues::OVERDUE_DAYS,
        ];
    }

    /** "Pay supplier": money paid against what the business owes a supplier. */
    public function paySupplier(Request $request, int $id)
    {
        $supplier = app(\App\Services\PurchaseWorkflow::class)->scoped(Supplier::query())->findOrFail($id);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'payment_method' => ['required', Rule::in(\App\Models\SupplierPayment::METHODS)],
            'paid_at' => ['nullable', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $payment = app(\App\Services\SupplierDues::class)->pay(
            $supplier, (float) $data['amount'], $data['payment_method'], $data['paid_at'] ?? null, $data['note'] ?? null, auth('admin')->user()
        );
        Alert::success(__('suppliers.payment_made'), __('suppliers.payment_made_text', [
            'amount' => \App\Support\Currency::format((float) $payment->amount), 'name' => $supplier->name,
        ]));
        $back = (string) $request->input('return_to', '');
        return $back !== '' && str_starts_with($back, url('/'))
            ? redirect()->to($back)
            : redirect()->route('contact.ledger', ['type' => 'supplier', 'id' => $supplier->id]);
    }

    //save supplier
    public function saveSupplier(Request $req){
        $workflow=app(\App\Services\PurchaseWorkflow::class);
        $isUpdate = (bool)$req->profileId;
        // Validate supplier form with uniqueness
        $req->validate([
            'fullName'      => ['required','string','min:2','max:150'],
            'mail'          => [
                'nullable','email','max:190',
                Rule::unique('suppliers','mail')->ignore($req->profileId)->where(fn($q)=>$q->whereNull('deleted_at'))
            ],
            'mobile'        => [
                'nullable','string','min:6','max:25',
                Rule::unique('suppliers','mobile')->ignore($req->profileId)->where(fn($q)=>$q->whereNull('deleted_at'))
            ],
            'country'       => ['nullable','string','max:100'],
            'state'         => ['nullable','string','max:100'],
            'city'          => ['nullable','string','max:100'],
            'area'          => ['nullable','string','max:150'],
            'openingBalance'=> ['nullable','integer'],
            'image'         => ['nullable','image','mimes:jpg,jpeg,png,webp','max:4096'],
            'remove_image'  => ['nullable','boolean'],
        ]);
        $data = $isUpdate ? $workflow->scoped(Supplier::withoutGlobalScopes())->findOrFail($req->profileId) : new Supplier();
        $requestedBusinessId=$req->input('businessId');
        if($isUpdate && ($requestedBusinessId===null || $requestedBusinessId==='')) {$requestedBusinessId=$data->businessId;}
        $businessId=$workflow->resolveBusinessId($requestedBusinessId);
        abort_if($isUpdate && (int)$data->businessId !== $businessId,403,'Suppliers cannot be moved between businesses through edit.');

        // Basic server-side sanitization and integer enforcement
        $data->name          = trim((string)$req->fullName);
        $data->openingBalance= (int)$req->openingBalance;
        $data->mail          = strtolower(trim((string)$req->mail));
        $data->mobile        = filled($req->mobile) ? trim((string)$req->mobile) : null;
        $data->country       = trim((string)$req->country);
        $data->state         = trim((string)$req->state);
        $data->city          = trim((string)$req->city);
        $data->area          = trim((string)$req->area);

        $data->businessId = $businessId;

        $oldImage = $data->image;
        $newImage = null;
        if ($req->hasFile('image')) {
            $newImage = app(\App\Support\BusinessUploads::class)->store($req->file('image'), (int) $businessId, 'suppliers');
            $data->image = $newImage;
        } elseif ($req->boolean('remove_image')) {
            $data->image = null;
        }

        if($data->save()){
            if ($oldImage && $oldImage !== $data->image) {
                app(\App\Support\BusinessUploads::class)->delete($oldImage);
            }
            $msg = $isUpdate ? __('common.supplier_updated') : __('common.supplier_created');
            Alert::success(__('common.notification_success'), $msg);
            return redirect(route('addSupplier'));
        }
        if ($newImage) app(\App\Support\BusinessUploads::class)->delete($newImage);
        Alert::error(__('common.notification_failed'),__('common.notification_supplier_profile_save_failed'));
        return back();
    }

    //edit supplier
     public function editSupplier($id){
        $workflow=app(\App\Services\PurchaseWorkflow::class);
        $data = $workflow->scoped(Supplier::withoutGlobalScopes())->findOrFail($id);
        return view('customer&supplier.addSupplier',['profile'=>$data]);
    }

    
    //delete supplier
    public function delSupplier($id, Request $request){
        $this->authorizeFullDelete($request);
        $data = Supplier::withTrashed()->find($id);
        if(!$data){
            Alert::error(__('common.notification_failed'),__('common.notification_supplier_not_found'));
            return back();
        }

        $deleteType = $request->input('deleteType', 'profileOnly');

        DB::beginTransaction();
        try{
            if($deleteType === 'fullDelete'){
                // Delete all related data (cascade delete)
                $this->cascadeDeleteSupplier($id);
                $data->forceDelete();
                Alert::success(__('common.notification_deleted'),__('common.notification_supplier_profile_and_all_related_records_deleted_successfully'));
            } else {
                // Delete only the profile (soft delete or just remove profile data)
                $data->delete(); // This will soft delete
                Alert::success(__('common.notification_deleted'),__('common.notification_supplier_profile_deleted_successfully_related_transactions_are_preserved'));
            }
            DB::commit();
        }catch(\Throwable $e){
            DB::rollBack();
            Alert::error(__('common.notification_failed'),__('common.notification_failed_to_delete_supplier').$e->getMessage());
        }
        return back();
    }

    // bulk delete suppliers
    public function bulkDeleteSupplier(Request $req){
        $this->authorizeFullDelete($req);
        $ids = $req->input('selected', []);
        if(!is_array($ids) || count($ids) === 0){
            Alert::error(__('common.notification_no_selection'),__('common.notification_no_suppliers_selected_for_deletion'));
            return back();
        }
        
        $deleteType = $req->input('deleteType', 'profileOnly');
        $clean = array_filter(array_map('intval', $ids));
        
        DB::beginTransaction();
        try{
            foreach($clean as $sid){
                $sup = Supplier::withTrashed()->find($sid);
                if(!$sup) continue;
                
                if($deleteType === 'fullDelete'){
                    // Delete all related data (cascade delete)
                    $this->cascadeDeleteSupplier($sid);
                    $sup->forceDelete();
                } else {
                    // Delete only the profile (soft delete)
                    $sup->delete();
                }
            }
            DB::commit();
            
            if($deleteType === 'fullDelete'){
                Alert::success(__('common.notification_deleted'),__('common.notification_selected_suppliers_and_all_related_records_deleted_successfully'));
            } else {
                Alert::success(__('common.notification_deleted'),__('common.notification_selected_supplier_profiles_deleted_related_transactions_are_preserved'));
            }
        }catch(\Throwable $e){
            DB::rollBack();
            Alert::error(__('common.notification_failed'),__('common.notification_failed_to_delete_selected_suppliers').$e->getMessage());
        }
        return back();
    }

    /**
     * Cascade delete all records related to a customer id.
     * This performs permanent deletes across related tables.
     */
    private function cascadeDeleteCustomer(int $id){
        // Sales belonging to this customer, including cancelled (soft-deleted) ones
        $saleIds = SaleProduct::withTrashed()->where('customerId', (string)$id)->pluck('id')->toArray();

        if(!empty($saleIds)){
            // invoice items referencing those sales
            InvoiceItem::withTrashed()->whereIn('saleId', $saleIds)->forceDelete();
            // return sale items referencing those sales
            ReturnSaleItem::whereIn('saleId', $saleIds)->delete();
            // sale returns (saleId column is text) - match as string
            SaleReturn::whereIn('saleId', array_map('strval',$saleIds))->delete();
            // delete the sales themselves
            SaleProduct::withTrashed()->whereIn('id', $saleIds)->forceDelete();
        }

        // Also delete any return_sale_items that reference this customer directly
        ReturnSaleItem::where('customerId', $id)->delete();
    }

    /**
     * Cascade delete all records related to a supplier id.
     * This performs permanent deletes across related tables.
     */
    private function cascadeDeleteSupplier(int $id){
        // Purchases belonging to this supplier
        $purchaseIds = PurchaseProduct::where('supplier', (string)$id)->pluck('id')->toArray();

        if(!empty($purchaseIds)){
            // invoice items referencing those purchases
            InvoiceItem::withTrashed()->whereIn('purchaseId', $purchaseIds)->forceDelete();
            // purchase returns that belong to those purchases
            PurchaseReturn::whereIn('purchaseId', $purchaseIds)->delete();
            // return purchase items linked to those purchases
            ReturnPurchaseItem::whereIn('purchaseId', $purchaseIds)->delete();
            // product stock rows tied to those purchases
            ProductStock::whereIn('purchaseId', $purchaseIds)->delete();
            // delete the purchases themselves
            PurchaseProduct::whereIn('id', $purchaseIds)->delete();
        }

        // Also delete any return_purchase_items that reference this supplier directly
        ReturnPurchaseItem::where('supplierId', $id)->delete();
    }

    // restore soft-deleted supplier
    public function restoreSupplier($id)
    {
        $sup = Supplier::onlyTrashed()->find($id);
        if(!$sup){
            Alert::error(__('common.notification_failed'),__('common.notification_supplier_not_found_or_not_deleted'));
            return back();
        }
        $sup->restore();
        Alert::success(__('common.notification_success'),__('common.notification_supplier_restored_successfully'));
        return back();
    }


    /** Read-only, business-scoped transaction history for one customer or supplier. */
    public function contactLedger(Request $request, string $type, int $id)
    {
        abort_unless(in_array($type, ['customer', 'supplier'], true), 404);

        $workflow = app(\App\Services\PurchaseWorkflow::class);
        $requestedBusiness = $request->query('businessId', auth('admin')->user()?->businessId);
        $businessId = $workflow->resolveBusinessId($requestedBusiness);
        $contact = ($type === 'customer' ? Customer::query() : Supplier::query())
            ->where('businessId', $businessId)->findOrFail($id);

        $transactions = collect();
        if ($type === 'customer') {
            $sales = SaleProduct::withoutGlobalScope('business')
                ->where('businessId', $businessId)
                ->where('customerId', $contact->id)
                ->orderByDesc('date')->orderByDesc('id')->get();
            $hasPayments = \Illuminate\Support\Facades\Schema::hasTable('customer_payments');
            $allocated = $hasPayments && $sales->isNotEmpty()
                ? \App\Models\CustomerPaymentAllocation::query()->whereIn('sale_product_id', $sales->pluck('id'))
                    ->selectRaw('sale_product_id, SUM(amount) AS amount')->groupBy('sale_product_id')->pluck('amount', 'sale_product_id')
                : collect();
            foreach ($sales as $sale) {
                $total = (float) ($sale->grandTotal ?? $sale->totalSale ?? 0);
                $paid = (float) ($sale->paidAmount ?? 0);
                // Money received later is listed as its own payment row, so the sale row keeps what was paid at the counter.
                $paidAtSale = max(0, round($paid - (float) ($allocated[$sale->id] ?? 0), 2));
                $transactions->push([
                    'kind' => 'sale',
                    'date' => $sale->date ?? $sale->created_at,
                    'sort_at' => $sale->created_at,
                    'reference' => $sale->invoice ?: __('common.invoice').' #'.$sale->id,
                    'url' => route('invoiceGenerate', ['id' => $sale->id]),
                    'description' => __('mobile.ledger_sale'),
                    'total' => $total,
                    'paid' => $paidAtSale,
                    'due' => max(0, $total - $paid),
                    'payment_method' => $sale->payment_method,
                    'tone' => 'warning',
                ]);
            }
            $payments = $hasPayments
                ? \App\Models\CustomerPayment::withoutGlobalScope('business')->where('businessId', $businessId)
                    ->where('customer_id', $contact->id)->with('receiver')->orderByDesc('paid_at')->orderByDesc('id')->get()
                : collect();
            foreach ($payments as $payment) {
                $transactions->push([
                    'kind' => 'payment',
                    'date' => $payment->paid_at,
                    'sort_at' => $payment->created_at,
                    'reference' => __('customers.method_'.$payment->payment_method),
                    'url' => null,
                    'description' => __('customers.payment_received_row'),
                    'total' => 0.0,
                    'paid' => (float) $payment->amount,
                    'due' => 0.0,
                    'payment_method' => $payment->payment_method,
                    'receiver' => $payment->receiver?->fullName,
                    'note' => $payment->note,
                    'tone' => 'success',
                ]);
            }
            $transactions = $transactions->sortByDesc(fn ($row) => [
                $row['date'] ? \Illuminate\Support\Carbon::parse($row['date'])->toDateString() : '0000-00-00',
                $row['sort_at'] ? \Illuminate\Support\Carbon::parse($row['sort_at'])->timestamp : 0,
            ])->values();

            $now = \Illuminate\Support\Carbon::now();
            $ageing = ['current' => 0.0, 'late' => 0.0, 'old' => 0.0];
            foreach ($sales as $sale) {
                $owing = round((float) $sale->grandTotal - (float) $sale->paidAmount, 2);
                if ($owing <= 0.004) {
                    continue;
                }
                $age = $sale->created_at ? $sale->created_at->diffInDays($now) : 0;
                $ageing[$age > 60 ? 'old' : ($age > 30 ? 'late' : 'current')] += $owing;
            }
            $saleIds = $sales->pluck('id')->map(fn ($id) => (string) $id)->all();
            $profile = [
                'invoices' => $sales->count(),
                'payments' => $payments->count(),
                'last_payment' => $payments->first(),
                'ageing' => $ageing,
                'returns' => $saleIds ? (float) SaleReturn::query()->whereIn('saleId', $saleIds)->sum('totalReturnAmount') : 0.0,
                'returns_count' => $saleIds ? SaleReturn::query()->whereIn('saleId', $saleIds)->count() : 0,
                'oldest_unpaid' => $sales->filter(fn ($sale) => (float) $sale->grandTotal - (float) $sale->paidAmount > 0.004)->sortBy('created_at')->first(),
            ];
        } else {
            $invoices = PurchaseInvoice::withoutGlobalScopes()
                ->where('businessId', $businessId)
                ->where('supplier_id', $contact->id)
                ->orderByDesc('purchase_date')->orderByDesc('id')->get();
            $hasSupplierPayments = \Illuminate\Support\Facades\Schema::hasTable('supplier_payments');
            $paidLaterByInvoice = $hasSupplierPayments && $invoices->isNotEmpty()
                ? \App\Models\SupplierPaymentAllocation::query()->whereIn('purchase_invoice_id', $invoices->pluck('id'))
                    ->selectRaw('purchase_invoice_id, SUM(amount) AS amount')->groupBy('purchase_invoice_id')->pluck('amount', 'purchase_invoice_id')
                : collect();
            foreach ($invoices as $invoice) {
                $transactions->push([
                    'kind' => 'purchase',
                    'date' => $invoice->purchase_date ?? $invoice->created_at,
                    'sort_at' => $invoice->created_at,
                    'reference' => $invoice->invoice ?: __('purchases.invoice').' #'.$invoice->id,
                    'url' => route('purchase.invoice.show', ['id' => $invoice->id]),
                    'description' => __('mobile.ledger_purchase'),
                    'total' => (float) $invoice->grand_total,
                    // Money paid later is its own payment row; the purchase keeps what was paid at the time.
                    'paid' => max(0, round((float) $invoice->paid_amount - (float) ($paidLaterByInvoice[$invoice->id] ?? 0), 2)),
                    'due' => (float) $invoice->due_amount,
                    'tone' => 'warning',
                ]);
            }

            // Old purchases without an invoice header remain visible and are counted once.
            $legacyLines = PurchaseProduct::withoutGlobalScopes()
                ->where('businessId', $businessId)
                ->where('supplier', $contact->id)
                ->whereNull('purchase_invoice_id')
                ->orderByDesc('purchase_date')->orderByDesc('id')->get();
            foreach ($legacyLines as $line) {
                $total = (float) ($line->grandTotal ?? $line->totalAmount ?? 0);
                $paidLater = $hasSupplierPayments ? (float) \App\Models\SupplierPaymentAllocation::query()->where('purchase_product_id', $line->id)->sum('amount') : 0.0;
                $transactions->push([
                    'kind' => 'purchase',
                    'sort_at' => $line->created_at,
                    'paid_later' => $paidLater,
                    'date' => $line->purchase_date ?? $line->created_at,
                    'reference' => $line->invoice ?: __('purchases.invoice').' #'.$line->id,
                    'url' => route('purchaseView', ['id' => $line->id]),
                    'description' => $line->product?->name ?: __('mobile.ledger_purchase'),
                    'total' => $total,
                    'paid' => max(0, round((float) ($line->paidAmount ?? 0) - $paidLater, 2)),
                    'due' => (float) ($line->dueAmount ?? max(0, $total - (float) ($line->paidAmount ?? 0))),
                    'tone' => 'warning',
                ]);
            }
            $supplierPayments = $hasSupplierPayments
                ? \App\Models\SupplierPayment::withoutGlobalScope('business')->where('businessId', $businessId)
                    ->where('supplier_id', $contact->id)->with('payer')->orderByDesc('paid_at')->orderByDesc('id')->get()
                : collect();
            foreach ($supplierPayments as $payment) {
                $transactions->push([
                    'kind' => 'payment',
                    'date' => $payment->paid_at,
                    'sort_at' => $payment->created_at,
                    'reference' => __('customers.method_'.$payment->payment_method),
                    'url' => null,
                    'description' => __('suppliers.payment_made_row'),
                    'total' => 0.0,
                    'paid' => (float) $payment->amount,
                    'due' => 0.0,
                    'payment_method' => $payment->payment_method,
                    'receiver' => $payment->payer?->fullName,
                    'note' => $payment->note,
                    'tone' => 'success',
                ]);
            }
            $transactions = $transactions->sortByDesc(fn ($row) => [
                $row['date'] ? \Illuminate\Support\Carbon::parse($row['date'])->toDateString() : '0000-00-00',
                !empty($row['sort_at']) ? \Illuminate\Support\Carbon::parse($row['sort_at'])->timestamp : 0,
            ])->values();

            $now = \Illuminate\Support\Carbon::now();
            $ageing = ['current' => 0.0, 'late' => 0.0, 'old' => 0.0];
            $unpaid = app(\App\Services\SupplierDues::class)->unpaid($contact);
            foreach ($unpaid as $unit) {
                $age = $unit['at'] ? \Illuminate\Support\Carbon::parse($unit['at'])->diffInDays($now) : 0;
                $ageing[$age > 60 ? 'old' : ($age > 30 ? 'late' : 'current')] += $unit['due'];
            }
            $oldestUnit = $unpaid->first();
            $profile = [
                'invoices' => $invoices->count() + $legacyLines->count(),
                'payments' => $supplierPayments->count(),
                'last_payment' => $supplierPayments->first(),
                'ageing' => $ageing,
                'oldest_unpaid' => $oldestUnit ? (object) ['created_at' => $oldestUnit['at']] : null,
            ];
        }

        $summary = [
            'total' => $transactions->sum('total'),
            'paid' => $transactions->sum('paid'),
            'due' => $transactions->sum('due'),
        ];

        $profile = $profile ?? null;

        return view('customer&supplier.ledger', compact('contact', 'type', 'transactions', 'summary', 'businessId', 'profile'));
    }

    
    // submit supplier by ajax
    public function createSupplier(Request $req){
        $workflow=app(\App\Services\PurchaseWorkflow::class);
        if($workflow->platform() && !$req->filled('businessId')){
            throw \Illuminate\Validation\ValidationException::withMessages([
                'businessId' => __('purchases.business_required'),
            ]);
        }
        $businessId=$workflow->resolveBusinessId($req->input('businessId'));
        // Validate incoming AJAX payload (keeps route unchanged)
        $payload = [
            'fullName'    => trim((string)$req->fullName),
            'email'       => strtolower(trim((string)$req->email)),
            'phoneNumber' => trim((string)$req->phoneNumber),
            'country'     => trim((string)$req->country),
            'state'       => trim((string)$req->state),
            'city'        => trim((string)$req->city),
            'area'        => trim((string)$req->area),
            'openingBalance' => (int)($req->openingBalance ?? 0),
        ];

        $validator = Validator::make($payload, [
            'fullName'    => ['required','string','min:2','max:150'],
            'email'       => ['nullable','email','max:190', function($attr,$value,$fail){
                                if(!empty($value)){
                                    $exists = Supplier::withTrashed()
                                        ->where('mail',$value)
                                        ->whereNull('deleted_at')
                                        ->exists();
                                    if($exists) $fail(__('common.email_taken'));
                                }
                            }],
            'phoneNumber' => ['nullable','string','min:6','max:25', function($attr,$value,$fail){
                                if(!empty($value)){
                                    $exists = Supplier::withTrashed()
                                        ->where('mobile',$value)
                                        ->whereNull('deleted_at')
                                        ->exists();
                                    if($exists) $fail('The mobile has already been taken.');
                                }
                            }],
            'country'     => ['nullable','string','max:100'],
            'state'       => ['nullable','string','max:100'],
            'city'        => ['nullable','string','max:100'],
            'area'        => ['nullable','string','max:150'],
            'openingBalance' => ['integer'],
        ]);

        if($validator->fails()){
            return [
                'data'    => '',
                'message' => __('common.api_validation_failed') . implode(', ', $validator->errors()->all()),
                'errors'  => $validator->errors()->toArray(),
            ];
        }

        $data = new Supplier();
        $data->businessId = $businessId;
        $data->name    = $payload['fullName'];
        $data->mail    = !empty($payload['email']) ? $payload['email'] : null;
        $data->mobile  = !empty($payload['phoneNumber']) ? $payload['phoneNumber'] : null;
        $data->country = !empty($payload['country']) ? $payload['country'] : null;
        $data->state   = !empty($payload['state']) ? $payload['state'] : null;
        $data->city    = !empty($payload['city']) ? $payload['city'] : null;
        $data->area    = !empty($payload['area']) ? $payload['area'] : null;
        $data->openingBalance = $payload['openingBalance'];
        
        $option = "";

        try{
            $saved = $data->save();
        }catch(\Throwable $e){
            return ['data'=> $option, 'message'=>__('common.api_error_there_was_an_error_please_try_again')];
        }

        if($saved){
            $getData = $workflow->scoped(Supplier::withoutGlobalScope('business'))->orderBy('id','DESC')->get();
            if(!empty($getData)){
                foreach($getData as $d){
                    $option .= '<option value="'.$d->id.'">'.$d->name.'</option>';
                }
            }
            return ['data'=> $option, 'message'=>__('common.api_success_form_successfully_submit')];
        }
        return ['data'=> $option, 'message'=>__('common.api_error_there_was_an_error_please_try_again')];
    }
}
