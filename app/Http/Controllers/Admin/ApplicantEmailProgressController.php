<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Notifications\ApplicantEmailProgress;
use Illuminate\Http\JsonResponse;

/** Asked again and again by an open page: like any visit, each request also sends waiting emails. */
class ApplicantEmailProgressController extends Controller
{
    public function __invoke(ApplicantEmailProgress $progress): JsonResponse
    {
        return response()->json($progress->read())->header('Cache-Control', 'no-store');
    }
}
