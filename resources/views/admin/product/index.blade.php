@extends('admin.layouts.master')

@section('content')
      <!-- Main Content -->
        <section class="section">
          <div class="section-header">
            <h1>Product</h1>
          </div>

          <div class="section-body">

            <div class="row">
              <div class="col-12">
                <div class="card">
                  <div class="card-header">
                    <h4>All Products</h4>
                    <div class="card-header-action">
                        <button type="button" id="bulk-delete-btn" class="btn btn-danger mr-2 d-none">
                            <i class="far fa-trash-alt"></i> Delete Selected (<span id="selected-count">0</span>)
                        </button>
                        <a href="{{route('admin.products.create')}}" class="btn btn-primary"><i class="fas fa-plus"></i> Create New</a>
                    </div>
                  </div>
                  <div class="card-body">
                    {{ $dataTable->table() }}
                  </div>

                </div>
              </div>
            </div>

          </div>
        </section>

@endsection

@push('scripts')
    {{ $dataTable->scripts(attributes: ['type' => 'module']) }}

    <script>
        $(document).ready(function(){
            $('body').on('click', '.change-status', function(){
                let isChecked = $(this).is(':checked');
                let id = $(this).data('id');

                $.ajax({
                    url: "{{route('admin.product.change-status')}}",
                    method: 'PUT',
                    data: {
                        status: isChecked,
                        id: id
                    },
                    success: function(data){
                        toastr.success(data.message)
                    },
                    error: function(xhr, status, error){
                        console.log(error);
                    }
                })

            })

            function syncBulkDeleteToolbar() {
                let $checkboxes = $('#product-table .product-checkbox');
                let total = $checkboxes.length;
                let checked = $checkboxes.filter(':checked').length;

                $('#selected-count').text(checked);
                $('#bulk-delete-btn').toggleClass('d-none', checked === 0);

                let selectAll = document.getElementById('select-all-products');
                if (selectAll) {
                    selectAll.checked = total > 0 && checked === total;
                    selectAll.indeterminate = checked > 0 && checked < total;
                }
            }

            $('body').on('change', '#select-all-products', function(){
                let isChecked = $(this).is(':checked');
                $('#product-table .product-checkbox').prop('checked', isChecked);
                syncBulkDeleteToolbar();
            });

            $('body').on('change', '#product-table .product-checkbox', function(){
                syncBulkDeleteToolbar();
            });

            $('#product-table').on('draw.dt', function(){
                syncBulkDeleteToolbar();
            });

            $('#bulk-delete-btn').on('click', function(){
                let ids = $('#product-table .product-checkbox:checked').map(function(){
                    return $(this).val();
                }).get();

                if (ids.length === 0) {
                    return;
                }

                Swal.fire({
                    title: 'Are you sure?',
                    text: `You are about to delete ${ids.length} selected product(s). You won't be able to revert this!`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#3085d6',
                    cancelButtonColor: '#d33',
                    confirmButtonText: 'Yes, delete them!'
                }).then((result) => {
                    if (result.isConfirmed) {
                        $.ajax({
                            type: 'DELETE',
                            url: "{{ route('admin.products.bulk-destroy') }}",
                            data: { ids: ids },
                            success: function(data){
                                if (data.status == 'success') {
                                    Swal.fire(
                                        'Deleted!',
                                        data.message,
                                        'success'
                                    );
                                    let dt = $('#product-table').DataTable();
                                    dt.ajax.reload(function() {
                                        if (dt.rows({ page: 'current' }).count() === 0 && dt.page() > 0) {
                                            dt.page('previous').draw('page');
                                        }
                                    }, false);
                                } else if (data.status == 'error') {
                                    Swal.fire(
                                        'Cant Delete',
                                        data.message,
                                        'error'
                                    );
                                }
                            },
                            error: function(xhr){
                                Swal.fire(
                                    'Error',
                                    xhr.responseJSON?.message || 'Something went wrong!',
                                    'error'
                                );
                            }
                        });
                    }
                });
            });
        })
    </script>
@endpush
