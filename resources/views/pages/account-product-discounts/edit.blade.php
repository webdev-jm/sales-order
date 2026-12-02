@extends('adminlte::page')

@section('title')
    Account Product Discounts - Edit
@endsection

@section('css')
@endsection

@section('content_header')
<div class="row">
    <div class="col-md-6">
        <h1>Account Product Discounts / Edit</h1>
    </div>
    <div class="col-md-6 text-right">
        <a href="{{route('account-product-discount.index')}}" class="btn btn-default"><i class="fa fa-arrow-left mr-2"></i>{{__('Back')}}</a>
    </div>
</div>
@endsection

@section('content')

<div class="card">
    <div class="card-header">
        <h3 class="card-title">Edit Account Product Discount</h3>
    </div>
    <div class="card-body">
        {!! Form::open(['method' => 'POST', 'route' => ['account-product-discount.update', $account_product_discount->id], 'id' => 'update_account_product_discount']) !!}
        {!! Form::close() !!}

        @include('pages.account-product-discounts._form', ['form_id' => 'update_account_product_discount'])
    </div>
    <div class="card-footer text-right">
        {!! Form::submit('Edit Account Product Discount', ['class' => 'btn btn-primary', 'form' => 'update_account_product_discount']) !!}
    </div>
</div>

@endsection

@section('js')
    @include('pages.account-product-discounts._select2')
@endsection

@section('footer')
@endsection

@section('right-sidebar')
sidebar
@endsection
