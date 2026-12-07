<?php

namespace Tests\Feature;

use App\Models\ExportRequest;
use App\Services\ExportFileBuilderService;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class CloudExportStorageTest extends TestCase
{
    public function test_xlsx_export_streams_to_storage_without_requiring_a_local_disk_path(): void
    {
        $export = new ExportRequest;
        $export->forceFill([
            'id' => 123,
            'file_name' => 'report.xlsx',
            'payload' => ['headings' => ['Name'], 'rows' => [['Example']]],
        ]);

        $disk = Mockery::mock();
        $disk->shouldReceive('put')->once()->with(
            'exports/123/report.xlsx',
            Mockery::on(function ($stream): bool {
                $this->assertIsResource($stream);
                $this->assertSame('PK', fread($stream, 2));

                return true;
            })
        )->andReturn(true);
        Storage::shouldReceive('disk')->with('private')->once()->andReturn($disk);

        $this->assertSame('exports/123/report.xlsx', app(ExportFileBuilderService::class)->buildXlsx($export));
    }
}
