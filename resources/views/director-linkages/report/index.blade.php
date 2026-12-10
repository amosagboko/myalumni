<x-layouts.director-linkages title="Report | Director Linkages">
    <x-admin.surface-styles />
    <x-admin.data-table-styles />

    <div class="main-content admin-surface admin-data-table">
        <div class="middle-sidebar-bottom">
            <div class="middle-sidebar-left pe-0">
                <div class="row">
                    <div class="col-12">
                        @include('director-linkages.partials.nysc-roster', [
                            'heading' => 'Report',
                            'indexRoute' => 'director-linkages.report',
                            'pdfRoute' => 'director-linkages.report.export.pdf',
                            'excelRoute' => 'director-linkages.report.export.excel',
                        ])
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-layouts.director-linkages>
