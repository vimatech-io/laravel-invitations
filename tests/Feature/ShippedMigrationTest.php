<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;

it('runs the tests against the migration the package ships', function () {
    $indexes = array_column(Schema::getIndexes(config('invitation.table')), 'name');

    expect($indexes)->toContain('inv_email_status_subject_idx');
});
