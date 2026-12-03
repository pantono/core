<?php

declare(strict_types=1);

use Pantono\Database\Migration\Base\BasePantonoMigration;

final class RateLimitMigration extends BasePantonoMigration
{
    public function up(): void
    {
        $this->table($this->addTablePrefix('rate_limit_hit'), ['id' => false, 'primary_key' => ['bucket_key', 'window_start']])
            ->addColumn('bucket_key', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('window_start', 'integer', ['null' => false])
            ->addColumn('hits', 'integer')
            ->addColumn('expires_at', 'integer')
            ->addIndex(['expires_at'])
            ->create();
    }

    public function down(): void
    {
        $this->table($this->addTablePrefix('rate_limit_hit'))->drop()->update();
    }
}
