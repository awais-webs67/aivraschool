<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Files uploaded inside a school portal now live in that school's own folder (schools/{id}/...).
 * Moves files uploaded before, and updates their paths. Missing files are left as they are.
 */
return new class extends Migration
{
    /** table => path columns */
    private const FILES = [
        'students' => ['photo_path'],
        'staff' => ['photo_path'],
        'homework' => ['attachment_path'],
        'notices' => ['attachment_path'],
        'expenses' => ['receipt_path'],
    ];

    public function up(): void
    {
        $disk = Storage::disk();

        foreach (self::FILES as $table => $columns) {
            foreach ($columns as $column) {
                DB::table($table)->whereNotNull($column)->where($column, 'not like', 'schools/%')
                    ->select('id', 'school_id', $column)->orderBy('id')
                    ->each(function ($row) use ($disk, $table, $column) {
                        $old = $row->{$column};
                        $new = 'schools/'.$row->school_id.'/'.$old;

                        if ($disk->exists($old) && ! $disk->exists($new) && $disk->move($old, $new)) {
                            DB::table($table)->where('id', $row->id)->update([$column => $new]);
                        }
                    });
            }
        }
    }

    public function down(): void
    {
        // Files stay in the school folders; their paths in the database still point to them.
    }
};
