<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\CacheCleaner;

class CacheController extends Controller
{
    public function clear(string $scope)
    {
        abort_unless(isset(CacheCleaner::SCOPES[$scope]), 404);
        CacheCleaner::clear($scope);
        $message = $scope === 'all' ? 'All cache cleared.' : CacheCleaner::SCOPES[$scope][0] . ' cache cleared.';

        return request()->expectsJson() ? response()->json(['message' => $message]) : back()->with('success', $message);
    }
}
