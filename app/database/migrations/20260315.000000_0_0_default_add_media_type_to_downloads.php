<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

class OrmDefaultAddMediaTypeToDownloads extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('downloads')
            ->addColumn('media_type', 'string', [
                'nullable' => true,
                'defaultValue' => null,
                'size' => 255,
                'comment' => '',
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('downloads')
            ->dropColumn('media_type')
            ->update();
    }
}
