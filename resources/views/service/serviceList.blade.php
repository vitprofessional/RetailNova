@extends('include') @section('backTitle'){{ __('navigation.service_history') }}@endsection @section('container')
@mobile
<section class="rn-m-list-page" data-rn-list="provided-services">
  @if(app(\App\Support\MobileNavigation::class)->allows('provideService'))
    <x-m.fab :url="route('provideService')" :label="__('mobile.new_service')" />
  @endif
  <ul class="rn-m-cards" role="list">
    @forelse(($provideList ?? []) as $row)
      <x-m.list-card :card="['id'=>$row->id,'url'=>route('provideServiceView',$row->id),'avatar'=>mb_substr($row->customerLabel(),0,1),'title'=>$row->customerLabel(),'subtitle'=>$row->serviceName,'amount'=>\App\Support\LocalizedNumber::money($row->amount ?? (($row->rate ?? 0)*($row->qty ?? 1))),'meta'=>array_values(array_filter([$row->created_at ? \App\Support\MobileDateTime::date($row->created_at) : null])),'badge'=>null,'actions'=>[['type'=>'link','label'=>__('common.view'),'url'=>route('provideServiceView',$row->id),'icon'=>'ri-eye-line'],['type'=>'link','label'=>__('common.print'),'url'=>route('provideServicePrint',$row->id),'icon'=>'ri-printer-line'],['type'=>'link','label'=>__('common.delete'),'url'=>route('delProvideService',$row->id),'icon'=>'ri-delete-bin-line']]]" />
    @empty
      <li class="rn-m-empty">{{ __('common.no_provided_services_found') }}</li>
    @endforelse
  </ul>
</section>
@else
<div class="card">
    <div class="card-body">
        <div class="row mt-4">
            <div class="col-lg-12">
                <div class="d-flex flex-wrap flex-wrap align-items-center justify-content-between mb-4">
                    <div>
                        <h4 class="">{{ __('common.provided_service_list') }}</h4>
                    </div>
                </div>
            </div>
            <div class="col-lg-12">
                <div class="table-responsive rounded mb-3 p-2">
                    <div class="d-flex flex-wrap align-items-end mb-3" style="gap:.5rem;">
                        <div class="rn-search-box" style="min-width:240px;">
                            <span class="rn-search-icon"><i class="las la-search"></i></span>
                            <input type="text" class="rn-search-input rn-filter-input" placeholder="{{ __('common.search') }}" data-table-target="provideServiceTable">
                            <button class="rn-search-clear">&times;</button>
                        </div>
                        <div>
                            <label class="mb-0">{{ __('common.customer') }}</label>
                            <select class="form-control rn-filter-input" data-table-target="provideServiceTable" data-filter-for="customer" style="min-width:180px;">
                                <option value="">{{ __('common.all') }}</option>
                                @foreach(($customerList ?? []) as $c)
                                    <option value="{{ strtolower($c->name) }}">{{ $c->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="mb-0">{{ __('common.service') }}</label>
                            <select class="form-control rn-filter-input" data-table-target="provideServiceTable" data-filter-for="service" style="min-width:160px;">
                                <option value="">{{ __('common.all') }}</option>
                                @foreach(($serviceNames ?? []) as $sn)
                                    <option value="{{ strtolower($sn) }}">{{ $sn }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="mb-0">{{ __('common.from') }}</label>
                            <input type="date" class="form-control rn-filter-input" data-table-target="provideServiceTable" data-filter-date="from">
                        </div>
                        <div>
                            <label class="mb-0">{{ __('common.to') }}</label>
                            <input type="date" class="form-control rn-filter-input" data-table-target="provideServiceTable" data-filter-date="to">
                        </div>
                    </div>
                    @include('partials.bulk-actions', ['deleteRoute' => 'providedServices.bulkDelete', 'printRoute' => 'providedServices.bulkPrint', 'pdfRoute' => 'providedServices.bulkPrintPdf', 'entity' => 'Provided Services'])
                    <table class="{{ count($provideList ?? []) > 0 ? 'data-tables ' : '' }}table mb-0 tbl-server-info rn-table-pro" id="provideServiceTable">
                        <thead class="bg-white text-uppercase">
                            <tr class="ligth ligth-data">
                                <th>
                                    <div class="checkbox d-inline-block">
                                        <input type="checkbox" class="checkbox-input" id="selectAllProvidedServices" />
                                        <label for="selectAllProvidedServices" class="mb-0"></label>
                                    </div>
                                </th>
                                <th>{{ __('common.customer') }}</th>
                                <th>{{ __('common.service') }}</th>
                                <th>{{ __('common.amount') }}</th>
                                <th>{{ __('common.date') }}</th>
                                <th>{{ __('common.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="ligth-body text-center">
                            @forelse(($provideList ?? []) as $row)
                            <tr data-date="{{ optional($row->created_at)->format('Y-m-d') }}" data-customer="{{ $row->customerLabel() }}">
                                <td>
                                    <div class="checkbox d-inline-block">
                                        <input type="checkbox" class="checkbox-input bulk-select" id="bulk-select-{{ $row->id }}" value="{{ $row->id }}" />
                                        <label for="bulk-select-{{ $row->id }}" class="mb-0"></label>
                                    </div>
                                </td>
                                <td class="text-left">{{ $row->customerLabel() }}</td>
                                <td class="text-left">{{ $row->serviceName }}</td>
                                <td>{{ number_format($row->amount ?? (($row->rate ?? 0)*($row->qty ?? 1)),2) }}</td>
                                <td>{{ optional($row->created_at)->format('Y-m-d') }}</td>
                                <td class="list-action">
                                    <a href="{{ route('provideServiceView', $row->id) }}" class="badge badge-info" data-toggle="tooltip" title="{{ __('common.view') }}"><i class="ri-eye-line mr-0"></i></a>
                                    <a href="{{ route('provideServicePrint', $row->id) }}" target="_blank" class="badge badge-primary" data-toggle="tooltip" title="{{ __('common.print') }}"><i class="ri-printer-line mr-0"></i></a>
                                    <a href="{{ route('delProvideService', $row->id) }}" class="badge badge-danger" data-toggle="tooltip" title="{{ __('common.delete') }}"><i class="ri-delete-bin-line mr-0"></i></a>
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="6" class="text-center">{{ __('common.no_provided_services_found') }}</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

@endmobile
@endsection
@section('scripts')
@include('partials.bulk-actions-script')
<script>
    // Initialize DataTables if available
    window.__jqOnReady(function(){
        try{
            if(window.jQuery && typeof jQuery.fn.DataTable === 'function'){
                var $t = jQuery('#provideServiceTable');
                if($t.length && !$t.find('tbody td[colspan]').length && !jQuery.fn.DataTable.isDataTable($t)){
                    $t.DataTable({ pageLength: 10, order: [], lengthChange:false });
                }
            }
        }catch(e){ console.warn('DataTable init failed', e); }
    });
</script>
@endsection
