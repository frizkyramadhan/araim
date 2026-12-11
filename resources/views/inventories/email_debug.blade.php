@extends('layouts.main')

@section('styles')
    <style>
        .asset-toolbar {
            position: sticky;
            top: 0;
            z-index: 2;
            background: #fff;
            padding-bottom: 8px;
        }

        .asset-list {
            max-height: 420px;
            overflow: auto;
            border: 1px solid #dee2e6;
            border-radius: 4px;
        }

        .asset-category+.asset-category {
            border-top: 1px solid #dee2e6;
        }

        .asset-category-head {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            background: #f8f9fa;
            cursor: pointer;
            user-select: none;
        }

        .asset-category-head:hover {
            background: #eef2f6;
        }

        .asset-category-body {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 4px 12px;
            padding: 8px 12px 12px 36px;
        }

        .asset-category.is-collapsed .asset-category-body {
            display: none;
        }

        .asset-item {
            display: flex;
            align-items: flex-start;
            gap: 6px;
            margin: 0;
            font-weight: 400;
            cursor: pointer;
        }

        .asset-item.is-hidden,
        .asset-category.is-empty {
            display: none;
        }

        .asset-count-badge {
            margin-left: auto;
            font-size: 12px;
        }
    </style>
@endsection

@section('content')
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h1 class="m-0">{{ $title }}</h1>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ url('/') }}">Home</a></li>
                        <li class="breadcrumb-item"><a href="{{ url('inventories') }}">Inventories</a></li>
                        <li class="breadcrumb-item active">Email Debug</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <section class="content">
        <div class="container-fluid">
            @if (session('success'))
                <div class="alert alert-success alert-dismissible">
                    <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
                    {{ session('success') }}
                </div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger alert-dismissible">
                    <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
                    {{ session('error') }}
                </div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger alert-dismissible">
                    <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
                    <ul class="mb-0 pl-3">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @php
                $selectedAssetIds = old('asset_ids', $notifyAssetIds);
                $assetGroups = $assets->groupBy(function ($asset) {
                    return optional($asset->category)->category_name ?: 'Uncategorized';
                });
            @endphp

            <form method="POST" action="{{ route('inventories.emailDebug.saveCc') }}">
                @csrf
                <div class="card card-primary">
                    <div class="card-header">
                        <h3 class="card-title"><strong>Pengaturan Notifikasi</strong></h3>
                    </div>
                    <div class="card-body">
                        <p class="text-muted mb-3">
                            Email otomatis saat inventory dibuat atau ditransfer. Penerima utama tetap email karyawan.
                            CC dan jenis aset diatur di sini.
                        </p>
                        <div class="row">
                            <div class="col-lg-4">
                                <div class="form-group">
                                    <label for="inventory_mail_cc">CC Email</label>
                                    <textarea name="inventory_mail_cc" id="inventory_mail_cc" rows="8"
                                        class="form-control @error('inventory_mail_cc') is-invalid @enderror"
                                        placeholder="satu email per baris&#10;cc1@arka.co.id&#10;cc2@arka.co.id">{{ old('inventory_mail_cc', str_replace(', ', "\n", $defaultCc)) }}</textarea>
                                    <small class="form-text text-muted">
                                        Satu email per baris, atau dipisah koma. Kosongkan jika tidak perlu CC.
                                        @if ($ccFromSavedSettings)
                                            Pengaturan tersimpan.
                                        @else
                                            Masih memakai nilai bawaan sampai disimpan.
                                        @endif
                                    </small>
                                    @error('inventory_mail_cc')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="col-lg-8">
                                <label>Jenis aset yang menerima notifikasi</label>
                                <div class="asset-toolbar d-flex flex-wrap align-items-center mb-2">
                                    <input type="search" id="assetSearch" class="form-control form-control-sm mr-2 mb-2"
                                        style="max-width: 280px;" placeholder="Cari jenis aset atau kategori">
                                    <button type="button" class="btn btn-sm btn-outline-primary mr-2 mb-2"
                                        id="assetSelectAll">Pilih semua</button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary mr-2 mb-2"
                                        id="assetClearAll">Hapus semua</button>
                                    <span class="badge badge-primary mb-2" id="assetCount">0 dipilih</span>
                                </div>
                                <div class="asset-list" id="assetList">
                                    @forelse ($assetGroups as $categoryName => $group)
                                        <div class="asset-category is-collapsed">
                                            <div class="asset-category-head">
                                                <input type="checkbox" class="category-toggle"
                                                    aria-label="Pilih kategori {{ $categoryName }}">
                                                <strong class="category-name">{{ $categoryName }}</strong>
                                                <i class="fas fa-chevron-down text-muted ml-1 category-chevron"></i>
                                                <span class="badge badge-light asset-count-badge cat-count">0/{{ $group->count() }}</span>
                                            </div>
                                            <div class="asset-category-body">
                                                @foreach ($group as $asset)
                                                    @php
                                                        $checked = $selectedAssetIds === null || in_array((int) $asset->id, array_map('intval', (array) $selectedAssetIds), true);
                                                    @endphp
                                                    <label class="asset-item" data-name="{{ strtolower($asset->asset_name . ' ' . $categoryName) }}">
                                                        <input type="checkbox" name="asset_ids[]" value="{{ $asset->id }}"
                                                            class="asset-check" {{ $checked ? 'checked' : '' }}>
                                                        <span>{{ $asset->asset_name }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        </div>
                                    @empty
                                        <div class="p-3 text-muted">Tidak ada jenis aset aktif.</div>
                                    @endforelse
                                </div>
                                <small class="form-text text-muted">
                                    Klik nama kategori untuk membuka daftar. Hanya yang dicentang yang mengirim email.
                                    Hapus semua centang untuk menonaktifkan notifikasi.
                                    @if ($notifyAssetIds === null)
                                        Belum disimpan: semua jenis aset masih menerima email.
                                    @endif
                                </small>
                                @error('asset_ids')
                                    <div class="text-danger small">{{ $message }}</div>
                                @enderror
                                @error('asset_ids.*')
                                    <div class="text-danger small">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </div>
                    <div class="card-footer">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Simpan pengaturan
                        </button>
                    </div>
                </div>
            </form>

            <div class="card card-dark">
                <div class="card-header">
                    <h3 class="card-title"><strong>Coba tampilan dan kirim test</strong></h3>
                    <div class="card-tools">
                        <a class="btn btn-warning text-dark btn-sm" href="{{ url('inventories') }}">
                            <i class="fas fa-undo-alt"></i> Back
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    <p class="text-muted mb-3">
                        Preview memakai data inventory yang dipilih. Kirim test tidak mengubah pengaturan di atas.
                    </p>

                    <form id="emailDebugForm" method="GET" action="{{ route('inventories.emailDebug.preview') }}"
                        target="_blank">
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="type">Jenis email</label>
                                    <select name="type" id="type" class="form-control" required>
                                        <option value="created"
                                            {{ old('type', request('type', 'created')) == 'created' ? 'selected' : '' }}>
                                            Inventory dibuat
                                        </option>
                                        <option value="transferred"
                                            {{ old('type', request('type')) == 'transferred' ? 'selected' : '' }}>
                                            Inventory ditransfer
                                        </option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-8">
                                <div class="form-group">
                                    <label for="inventory_id">Inventory sumber isi email</label>
                                    <select name="inventory_id" id="inventory_id" class="form-control select2" required
                                        style="width: 100%;">
                                        <option value="">-- Pilih inventory --</option>
                                        @foreach ($inventories as $inv)
                                            <option value="{{ $inv->id }}"
                                                {{ (string) old('inventory_id', request('inventory_id')) === (string) $inv->id ? 'selected' : '' }}>
                                                {{ $inv->inventory_no }}
                                                @if ($inv->asset)
                                                    — {{ $inv->asset->asset_name }}
                                                @endif
                                                @if ($inv->employee)
                                                    — {{ $inv->employee->fullname }}
                                                @endif
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="form-group" id="fromInventoryGroup" style="display: none;">
                            <label for="from_inventory_id">Inventory asal (opsional, untuk konteks transfer)</label>
                            <select name="from_inventory_id" id="from_inventory_id" class="form-control select2"
                                style="width: 100%;">
                                <option value="">-- Tidak ada --</option>
                                @foreach ($inventories as $inv)
                                    <option value="{{ $inv->id }}"
                                        {{ (string) old('from_inventory_id', request('from_inventory_id')) === (string) $inv->id ? 'selected' : '' }}>
                                        {{ $inv->inventory_no }}
                                        @if ($inv->employee)
                                            — {{ $inv->employee->fullname }}
                                        @endif
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="mail_to">Kirim test ke</label>
                                    <input type="text" name="mail_to" id="mail_to"
                                        class="form-control @error('mail_to') is-invalid @enderror"
                                        value="{{ old('mail_to') }}" placeholder="nama@arka.co.id">
                                    <small class="form-text text-muted">Wajib diisi hanya saat kirim test. Boleh lebih dari satu, pisahkan koma.</small>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="mail_cc">CC test</label>
                                    <input type="text" name="mail_cc" id="mail_cc"
                                        class="form-control @error('mail_cc') is-invalid @enderror"
                                        value="{{ old('mail_cc', $defaultCc) }}"
                                        placeholder="cc@arka.co.id">
                                    <small class="form-text text-muted">Hanya untuk email test ini.</small>
                                </div>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-info">
                            <i class="fas fa-eye"></i> Lihat di browser
                        </button>
                        <button type="submit" class="btn btn-success" form="emailDebugSendForm"
                            onclick="return syncSendForm();">
                            <i class="fas fa-paper-plane"></i> Kirim email test
                        </button>
                    </form>

                    <form id="emailDebugSendForm" method="POST" action="{{ route('inventories.emailDebug.send') }}"
                        class="d-none">
                        @csrf
                        <input type="hidden" name="type" id="send_type">
                        <input type="hidden" name="inventory_id" id="send_inventory_id">
                        <input type="hidden" name="from_inventory_id" id="send_from_inventory_id">
                        <input type="hidden" name="mail_to" id="send_mail_to">
                        <input type="hidden" name="mail_cc" id="send_mail_cc">
                    </form>
                </div>
            </div>
        </div>
    </section>
@endsection

@section('scripts')
    <script>
        function toggleFromInventory() {
            var type = document.getElementById('type').value;
            document.getElementById('fromInventoryGroup').style.display = (type === 'transferred') ? 'block' : 'none';
        }

        function syncSendForm() {
            var mailTo = document.getElementById('mail_to').value.trim();
            if (!mailTo) {
                alert('Isi alamat email tujuan untuk kirim test.');
                return false;
            }
            if (!document.getElementById('inventory_id').value) {
                alert('Pilih inventory sebagai sumber isi email.');
                return false;
            }

            document.getElementById('send_type').value = document.getElementById('type').value;
            document.getElementById('send_inventory_id').value = document.getElementById('inventory_id').value;
            document.getElementById('send_from_inventory_id').value = document.getElementById('from_inventory_id').value;
            document.getElementById('send_mail_to').value = mailTo;
            document.getElementById('send_mail_cc').value = document.getElementById('mail_cc').value;
            return true;
        }

        function refreshAssetPicker() {
            var total = 0;
            var checked = 0;
            document.querySelectorAll('.asset-category').forEach(function(category) {
                var boxes = category.querySelectorAll('.asset-check');
                var visibleBoxes = [];
                var categoryChecked = 0;
                boxes.forEach(function(box) {
                    var item = box.closest('.asset-item');
                    if (!item.classList.contains('is-hidden')) {
                        visibleBoxes.push(box);
                    }
                    if (box.checked) {
                        categoryChecked++;
                        checked++;
                    }
                    total++;
                });
                var toggle = category.querySelector('.category-toggle');
                var visibleChecked = visibleBoxes.filter(function(box) {
                    return box.checked;
                }).length;
                toggle.checked = visibleBoxes.length > 0 && visibleChecked === visibleBoxes.length;
                toggle.indeterminate = visibleChecked > 0 && visibleChecked < visibleBoxes.length;
                var count = category.querySelector('.cat-count');
                count.textContent = categoryChecked + '/' + boxes.length;
            });
            document.getElementById('assetCount').textContent = checked + ' dari ' + total + ' dipilih';
        }

        function filterAssets() {
            var query = document.getElementById('assetSearch').value.trim().toLowerCase();
            document.querySelectorAll('.asset-category').forEach(function(category) {
                var visible = 0;
                category.querySelectorAll('.asset-item').forEach(function(item) {
                    var match = query === '' || item.getAttribute('data-name').indexOf(query) !== -1;
                    item.classList.toggle('is-hidden', !match);
                    if (match) {
                        visible++;
                    }
                });
                category.classList.toggle('is-empty', visible === 0);
                if (query !== '' && visible > 0) {
                    category.classList.remove('is-collapsed');
                }
            });
            refreshAssetPicker();
        }

        document.addEventListener('DOMContentLoaded', function() {
            toggleFromInventory();
            document.getElementById('type').addEventListener('change', toggleFromInventory);

            if (typeof $ !== 'undefined' && $.fn.select2) {
                $('.select2').select2({
                    theme: 'bootstrap4',
                    width: '100%'
                });
            }

            var list = document.getElementById('assetList');
            if (!list) {
                return;
            }

            list.addEventListener('click', function(event) {
                var head = event.target.closest('.asset-category-head');
                if (!head || event.target.classList.contains('category-toggle')) {
                    return;
                }
                head.parentElement.classList.toggle('is-collapsed');
            });

            list.addEventListener('change', function(event) {
                if (event.target.classList.contains('category-toggle')) {
                    var category = event.target.closest('.asset-category');
                    category.querySelectorAll('.asset-item:not(.is-hidden) .asset-check').forEach(function(box) {
                        box.checked = event.target.checked;
                    });
                }
                refreshAssetPicker();
            });

            document.getElementById('assetSearch').addEventListener('input', filterAssets);
            document.getElementById('assetSelectAll').addEventListener('click', function() {
                document.querySelectorAll('.asset-item:not(.is-hidden) .asset-check').forEach(function(box) {
                    box.checked = true;
                });
                refreshAssetPicker();
            });
            document.getElementById('assetClearAll').addEventListener('click', function() {
                document.querySelectorAll('.asset-item:not(.is-hidden) .asset-check').forEach(function(box) {
                    box.checked = false;
                });
                refreshAssetPicker();
            });

            refreshAssetPicker();
        });
    </script>
@endsection
