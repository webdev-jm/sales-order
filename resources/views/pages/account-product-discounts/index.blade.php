@extends('adminlte::page')

@section('title')
    Account Product Discounts
@endsection

@section('css')
@endsection

@section('content_header')
<div class="row">
    <div class="col-md-6">
        <h1>Account Product Discounts</h1>
    </div>
    <div class="col-md-6 text-right">
        @can('account product discount create')
        <a href="{{route('account-product-discount.create')}}" class="btn btn-primary"><i class="fas fa-plus mr-1"></i>Add Account Product Discount</a>
        <a href="#" class="btn btn-warning" id="btn-upload"><i class="fa fa-upload mr-1"></i>Upload</a>
        @endcan
    </div>
</div>
@endsection

@section('content')
{!! Form::open(['method' => 'GET', 'route' => ['account-product-discount.index'], 'id' => 'search_form']) !!}
{!! Form::close() !!}

<div class="callout callout-info">
    <p class="mb-0">
        Sales orders take the discount off each line. A product listed here for the account gets these percentages, each taken off what the one before left.
        A product not listed gets the account's discount. With neither, the line has no discount.
        A row with no percentage means no discount for that product, even when the account has one.
    </p>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">List of Account Product Discounts</h3>
        <div class="card-tools">
            <div class="input-group input-group-sm" style="width: 150px;">
                {!! Form::text('search', $search, ['class' => 'form-control float-right', 'placeholder' => 'Search', 'form' => 'search_form']) !!}
                <div class="input-group-append">
                    <button type="submit" class="btn btn-default" form="search_form">
                        <i class="fas fa-search"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>
    <div class="card-body table-responsive p-0">
        <table class="table table-hover text-nowrap table-sm">
            <thead>
                <tr>
                    <th>Account</th>
                    <th>Product</th>
                    <th class="text-right">Discount 1</th>
                    <th class="text-right">Discount 2</th>
                    <th class="text-right">Discount 3</th>
                    <th>Line Discount</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($account_product_discounts as $account_product_discount)
                <tr>
                    <td>[{{$account_product_discount->account->account_code ?? ''}}] {{$account_product_discount->account->account_name ?? ''}}</td>
                    <td>[{{$account_product_discount->product->stock_code ?? ''}}] {{$account_product_discount->product->description ?? ''}} {{$account_product_discount->product->size ?? ''}}</td>
                    <td class="text-right">{{isset($account_product_discount->discount_1) ? number_format($account_product_discount->discount_1, 2).'%' : '-'}}</td>
                    <td class="text-right">{{isset($account_product_discount->discount_2) ? number_format($account_product_discount->discount_2, 2).'%' : '-'}}</td>
                    <td class="text-right">{{isset($account_product_discount->discount_3) ? number_format($account_product_discount->discount_3, 2).'%' : '-'}}</td>
                    <td>{{$account_product_discount->label()}}</td>
                    <td class="text-right">
                        @can('account product discount edit')
                            <a href="{{route('account-product-discount.edit', $account_product_discount->id)}}" title="edit"><i class="fas fa-edit text-success mx-1"></i></a>
                        @endcan
                        @can('account product discount delete')
                            <a href="#" title="delete" class="btn-delete" data-id="{{$account_product_discount->id}}"><i class="fas fa-trash-alt text-danger mx-1"></i></a>
                        @endcan
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" class="text-center text-muted">No account product discounts{{$search !== '' ? ' match the search' : ' yet'}}.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer">
        {{$account_product_discounts->links()}}
    </div>
</div>

<div class="modal fade" id="modal-upload">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title">Upload Account Product Discounts</h4>
            </div>
            <div class="modal-body">
                {!! Form::open(['method' => 'POST', 'route' => ['account-product-discount.upload'], 'id' => 'upload_form', 'enctype' => 'multipart/form-data']) !!}
                {!! Form::close() !!}

                <p>
                    Columns, with a header on the first row:
                    <b>Account Code</b>, <b>Stock Code</b>, <b>Discount 1</b>, <b>Discount 2</b>, <b>Discount 3</b>.
                </p>
                <p class="text-muted">
                    Enter each discount as a percentage, for example 10 for 10%. A product the account already has is replaced. Leave all three blank for no discount on that product.
                </p>

                <div class="row">
                    <div class="col-12">
                        <div class="form-group">
                            <div class="custom-file">
                                {!! Form::file('upload_file', ['class' => 'custom-file-input'.($errors->has('upload_file') ? ' is-invalid' : ''), 'form' => 'upload_form', 'accept' => '.xlsx, .xls, application/vnd.ms-excel, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']) !!}
                                {!! Form::label('upload_file', 'Upload File', ['class' => 'custom-file-label']) !!}
                            </div>
                            <p class="text-danger">{{$errors->first('upload_file')}}</p>
                        </div>
                    </div>
                </div>

            </div>
            <div class="modal-footer text-right">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                {!! Form::submit('Upload', ['class' => 'btn btn-primary', 'form' => 'upload_form']) !!}
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="loadingModal" tabindex="-1" data-keyboard="false" data-backdrop="static" role="dialog" aria-labelledby="loadingModal" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title text-center">UPLOADING......</h5>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-sm-12 text-center">
                        <i class="fa fa-spinner fa-spin fa-xl"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modal-delete">
    <div class="modal-dialog">
        <livewire:confirm-delete/>
    </div>
</div>

@endsection

@section('js')
<script>
    $(function() {
        $('#btn-upload').on('click', function(e){
            e.preventDefault();
            $('#modal-upload').modal('show');
        });

        $('#upload_form').on('submit', function() {
            $('#modal-upload').modal('hide');
            $('#loadingModal').modal('show');
        });

        $('body').on('click', '.btn-delete', function(e) {
            e.preventDefault();
            var id = $(this).data('id');
            Livewire.dispatch('setDeleteModel', ['AccountProductDiscount', id]);
            $('#modal-delete').modal('show');
        });
    });
</script>
@endsection

@section('footer')
@endsection

@section('right-sidebar')
sidebar
@endsection
