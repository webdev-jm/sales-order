<div>
    <div class="card">
        <div class="card-header bg-success">
            <h3 class="card-title pb-1">ORDER SUMMARY</h3>
            <div class="card-tools" wire:loading>
                <i class="fa fa-sm fa-circle-notch fast-spin"></i>
            </div>
            <div class="card-tools" wire:offline>
                <i class="fa fa-circle text-danger mr-1"></i>
                Your are currently offline
            </div>
        </div>
        <div class="card-body">
            
            <div class="row">

                <div class="col-lg-6">
                    <div class="form-group">
                        <label>TOTAL</label>
                        <input type="text" class="form-control bg-white text-right" readonly wire:model.live="total">
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="form-group">
                        <label>ACCOUNT DISCOUNT</label>
                        <input type="text" class="form-control bg-white" readonly value="{{$discount->description ?? '0'}}">
                        <small class="text-muted">Taken off each line of a product with no discount of its own.</small>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="form-group">
                        <label>TOTAL NET DISCOUNT</label>
                        <input type="text" class="form-control bg-white text-right" readonly wire:model.live="grand_total">
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="form-group">
                        <label>PO value</label>
                        <small class="ml-1"><i class="fas fa-asterisk text-danger"></i></small>
                        <input type="number" class="form-control bg-white{{isset($po_message) && $po_message != '' ? ' is-invalid' : ''}}" wire:model.lazy="po_value" wire:change="change_po_value">
                        @if(isset($po_message) && $po_message != '')
                            <p class="text-danger"><b>NOTE:</b> {{$po_message}}</p>
                        @endif
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="form-group">
                        <label>Total Quantity</label>
                        <input type="text" class="form-control bg-white text-right" readonly value="{{number_format($orders['total_quantity'] ?? 0, 2)}}">
                    </div>
                </div>
            </div>

        </div>
    </div>

    <div class="card">
        <div class="card-header bg-success">
            <h3 class="card-title pb-1">ORDER DETAILS</h3>
            <div class="card-tools" wire:loading>
                <i class="fa fa-sm fa-circle-notch fast-spin"></i>
            </div>
            <div class="card-tools" wire:offline>
                <i class="fa fa-circle text-danger mr-1"></i>
                Your are currently offline
            </div>
        </div>
        <div class="card-body table-responsive p-0">
            <table class="table table-bordered table-sm">
                <thead class="bg-secondary">
                    <tr>
                        <th></th>
                        <th class="align-middle">Product</th>
                        <th class="text-center align-middle">Unit</th>
                        <th class="text-center align-middle">Quantity</th>
                        <th class="text-center align-middle">Total</th>
                        <th class="text-center align-middle">Line Discount</th>
                        <th class="text-center align-middle">Total less line discount</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $num = 0;
                    @endphp
                    @if(!empty($orders['items']))
                        @foreach($orders['items'] as $order)
                            @php
                                $num++;
                            @endphp
                            <tr wire:key="order-{{ $loop->index }}">
                                <td class="align-middle text-center p-0 font-weight-bold" rowspan="{{count($order['data']) + 1}}">{{$num}}.</td>
                                <td class="align-middle p-2" rowspan="{{count($order['data']) + 1}}">
                                    <span class="font-weight-bold">{{$order['stock_code']}}</span>
                                    <br>
                                    <span>{{$order['description']}}</span>
                                    <span class="text-muted">[{{$order['size']}}]</span>
                                </td>
                            </tr>
                            @foreach($order['data'] as $uom => $data)
                            <tr wire:key="data-{{ $uom }}">
                                <td class="text-center align-middle p-0">{{$uom}}</td>
                                <td class="text-right align-middle p-1">{{number_format($data['quantity'], 2)}}</td>
                                <td class="text-right align-middle p-1">{{number_format($data['total'], 2)}}</td>
                                <td class="text-right align-middle p-1">
                                    {{$data['discount'] ?? '0'}}
                                    @if(!empty($data['discount_source']))
                                        <small class="d-block text-muted">{{$data['discount_source'] === \App\Services\LineDiscounts::PRODUCT ? 'product discount' : 'account discount'}}</small>
                                    @endif
                                </td>
                                <td class="text-right align-middle p-1">{{number_format($data['discounted'], 2)}}</td>
                            </tr>
                            @endforeach
                        @endforeach
                    @endif
                </tbody>
            </table>
        </div>
        <div class="card-footer">
        </div>
    </div>
</div>
