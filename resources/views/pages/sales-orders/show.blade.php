@extends('adminlte::page')

@section('title')
    Sales Orders - Details
@endsection

@section('css')
<style>
    .bg-thead {
        background-color: #b1b1b1;
        color: rgb(255, 255, 255);
    }
</style>
@endsection

@section('content_header')
<div class="row">
    <div class="col-md-6">
        <h1>Sales Orders / Details</h1>
    </div>
    <div class="col-md-6 text-right">
        <a href="{{URL::previous()}}" class="btn btn-default"><i class="fas fa-arrow-left mr-1"></i>{{__('Back')}}</a>
    </div>
</div>
@endsection

@section('content')
@if($completedCancel = $sales_order->completed_cancel_request)
    <div class="callout callout-danger">
        <i class="fas fa-ban mr-1"></i>
        Cancelled by {{ $completedCancel->processor?->fullName() ?? 'SCM' }} on {{ $completedCancel->closed_at?->format('M j, Y g:i A') }}
        through cancel request
        @if(auth()->user()->can('so cancel request process') || (int) $completedCancel->user_id === (int) auth()->id())
            <a href="{{ route('so-cancel-request.show', $completedCancel->id) }}">{{ $completedCancel->request_number }}</a>.
        @else
            {{ $completedCancel->request_number }}.
        @endif
    </div>
@endif

<div class="invoice p-3 mb-3">
    <div class="row">
        <div class="col-12">
            <h4>
                {{$sales_order->control_number}}
                <small class="float-right">
                    @if($sales_order->status == 'cancelled')
                    <span class="badge badge-danger">cancelled</span>
                    @elseif(!empty($sales_order->upload_status))
                    <span class="badge {{$sales_order->upload_status == 1 ? 'badge-info' : 'badge-warning'}}">{{$sales_order->upload_status == 1 ? 'Uploaded' : 'Upload Error'}}</span>
                    @else
                    <span class="badge {{$sales_order->status == 'draft' ? 'badge-secondary' : 'badge-success'}}">{{$sales_order->status}}</span>
                    @endif
                </small>
            </h4>
        </div>
    </div>
    
    <div class="row invoice-info">
        <div class="col-sm-4 invoice-col">
            Ship to Address
            <address>
                <strong>{{$sales_order->ship_to_name}}</strong><br>
                {{$sales_order->ship_to_building}}<br>
                {{$sales_order->ship_to_street}}<br>
                {{$sales_order->ship_to_city}}<br>
                {{$sales_order->ship_to_postal}}
            </address>
        </div>
        
        <div class="col-sm-4 invoice-col">
            <b>PO Number: {{$sales_order->po_number}}</b><br>
            <b>PO Value:</b> {{number_format($sales_order->po_value, 2)}}<br>
            <b>Order Date:</b> {{$sales_order->order_date}}<br>
            <b>Ship Date:</b> {{$sales_order->ship_date}}<br>
            <b>Account Discount:</b> {{$sales_order->account_login->account->discount->description ?? ''}}<br>
            <b>Account:</b> [{{$sales_order->account_login->account->account_code}}] {{$sales_order->account_login->account->short_name}}
        </div>

        <div class="col-sm-4 invoice-col">
            <b>Reference:</b> {{$sales_order->reference}}<br>
            <b>PO Attachment:</b>
            @if(!empty($sales_order->attachment))
                <a href="{{route('sales-order.attachment', $sales_order->id)}}" target="_blank">
                    <i class="fa {{$sales_order->attachment->isPdf() ? 'fa-file-pdf text-danger' : 'fa-file'}} mx-1"></i>{{$sales_order->attachment->file_name}}
                </a>
                @if($sales_order->attachment->scanLevel())
                    @php
                        $scan_badge = ['high' => 'badge-success', 'medium' => 'badge-warning', 'low' => 'badge-danger'][$sales_order->attachment->scanLevel()];
                    @endphp
                    <span class="badge {{ $scan_badge }}" title="How sure the AI was about what it read from this PO">
                        AI scan {{ \App\Services\ScanConfidence::LEVELS[$sales_order->attachment->scanLevel()] }} {{ $sales_order->attachment->scan_confidence }}
                    </span>
                @endif
            @else
                <span class="text-muted">none</span>
            @endif
            <br>
            <b>Shipping Instruction:</b><br>
            <p>
                {{$sales_order->shipping_instruction}}
            </p>
        </div>
    </div>
    
    <div class="row">
        @foreach($parts as $key => $part)
        <div class="col-12">
            <label>Part {{$part->part}} <a href="#" class="badge badge-info">{{$reference_arr[$key] ?? ''}}</a></label>
        </div>
        <div class="col-12 table-responsive">
            <table class="table table-sm table-bordered">
                <thead class="bg-thead">
                    <tr>
                        <th>#</th>
                        <th class="align-middle">Stock Code</th>
                        <th class="align-middle">Description</th>
                        <th class="align-middle">Unit</th>
                        <th class="align-middle">Quantity</th>
                        <th class="align-middle">Total</th>
                        <th class="align-middle">Line Discount</th>
                        <th class="align-middle">Total less discount</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $num = 0;
                        $quantity_total = 0;
                        $sales_total = 0;
                        $sales_total_less_disc = 0;
                    @endphp
                    @foreach($sales_order->order_products()->where('part', $part->part)->get() as $order_product)
                    @php
                        $num++;
                    @endphp
                    <tr>
                        <td rowspan="{{$order_product->product_uoms->count() + 1}}" class="align-middle text-center">{{$num}}</td>
                        <td rowspan="{{$order_product->product_uoms->count() + 1}}" class="align-middle">{{$order_product->product->stock_code}}</td>
                        <td rowspan="{{$order_product->product_uoms->count() + 1}}" class="align-middle">{{$order_product->product->description}} [{{$order_product->product->size}}]</td>
                    </tr>
                        @foreach($order_product->product_uoms as $uom)
                        @php
                            $quantity_total += $uom->quantity;
                            $sales_total += $uom->uom_total;
                            $sales_total_less_disc +=$uom->uom_total_less_disc;
                        @endphp
                        <tr>
                            <td>{{$uom->uom}}</td>
                            <td class="text-right">{{$uom->quantity}}</td>
                            <td class="text-right">{{number_format($uom->uom_total, 2)}}</td>
                            <td class="text-right">
                                {{$uom->discountLabel()}}
                                @if(!empty($uom->discount_source))
                                    <small class="d-block text-muted">{{$uom->discount_source === \App\Services\LineDiscounts::PRODUCT ? 'product discount' : 'account discount'}}</small>
                                @endif
                            </td>
                            <td class="text-right">{{number_format($uom->uom_total_less_disc, 2)}}</td>
                        </tr>
                        @endforeach
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="4">TOTAL</th>
                        <th class="text-right">{{number_format($quantity_total)}}</th>
                        <th class="text-right">{{number_format($sales_total, 2)}}</th>
                        <th></th>
                        <th class="text-right">{{number_format($sales_total_less_disc, 2)}}</th>
                    </tr>
                </tfoot>
            </table>
        </div>
        @endforeach
    </div>

    <div class="row">
        <div class="col-lg-6">
            <p class="lead">Order Summary</p>
            <div class="table-responsive">
                <table class="table">
                    <tr>
                        <th style="width:50%">Total:</th>
                        <td class="text-right">{{number_format($sales_order->total_sales, 2)}}</td>
                    </tr>
                    <tr>
                        <th>Discount</th>
                        <td class="text-right">{{number_format($sales_order->total_sales - $sales_order->grand_total, 2)}}</td>
                    </tr>
                    <tr>
                        <th>Total Less Discount</th>
                        <td class="text-right">{{number_format($sales_order->grand_total, 2)}}</td>
                    </tr>
                </table>
            </div>
        </div>
    </div>

    <livewire:sales-order-cancel-request.create :sales-order-id="$sales_order->id" />

</div>

@endsection

@section('footer')
@endsection

@section('right-sidebar')
sidebar
@endsection