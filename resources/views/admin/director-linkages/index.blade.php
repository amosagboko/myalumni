<x-alumniadmin-dashboard title="Director Linkages | FuLafia Alumni">
    <x-admin.surface-styles />
    <x-admin.data-table-styles />

    <div class="main-content admin-surface admin-data-table">
        <div class="middle-sidebar-bottom">
            <div class="middle-sidebar-left pe-0">
                <div class="row">
                    <div class="col-12">
                        @include('director-linkages.partials.nysc-roster', [
                            'heading' => 'Director Linkages',
                            'indexRoute' => 'admin.director-linkages.index',
                            'pdfRoute' => 'admin.director-linkages.export.pdf',
                            'excelRoute' => 'admin.director-linkages.export.excel',
                        ])
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-alumniadmin-dashboard>
