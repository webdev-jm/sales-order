{{-- Fields shared by the add and edit pages. Needs $form_id, $account_options, $product_options and, when editing, $account_product_discount. --}}
<div class="row">

    <div class="col-md-6">
        <div class="form-group">
            {!! Form::label('account_id', 'Account') !!}
            {!! Form::select('account_id', $account_options, array_key_first($account_options), ['class' => 'form-control'.($errors->has('account_id') ? ' is-invalid' : ''), 'form' => $form_id]) !!}
            <p class="text-danger">{{$errors->first('account_id')}}</p>
        </div>
    </div>

    <div class="col-md-6">
        <div class="form-group">
            {!! Form::label('product_id', 'Product') !!}
            {!! Form::select('product_id', $product_options, array_key_first($product_options), ['class' => 'form-control'.($errors->has('product_id') ? ' is-invalid' : ''), 'form' => $form_id]) !!}
            <p class="text-danger">{{$errors->first('product_id')}}</p>
        </div>
    </div>

    @foreach(['discount_1' => 'Discount 1 (%)', 'discount_2' => 'Discount 2 (%)', 'discount_3' => 'Discount 3 (%)'] as $field => $label)
    <div class="col-md-4">
        <div class="form-group">
            {!! Form::label($field, $label) !!}
            {!! Form::number($field, old($field, $account_product_discount->{$field} ?? null), ['class' => 'form-control'.($errors->has($field) ? ' is-invalid' : ''), 'form' => $form_id, 'step' => '0.01', 'min' => 0, 'max' => 100, 'placeholder' => 'none']) !!}
            <p class="text-danger">{{$errors->first($field)}}</p>
        </div>
    </div>
    @endforeach

    <div class="col-12">
        <p class="text-muted mb-0">
            Each discount is taken off what the one before left: 10 and 5 take 14.5% off a line.
            Leave all three blank for no discount on this product, even when the account has one.
        </p>
    </div>

</div>
