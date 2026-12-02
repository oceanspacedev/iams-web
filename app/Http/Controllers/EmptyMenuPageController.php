<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class EmptyMenuPageController extends Controller
{
    /**
     * Render a blank placeholder page for upcoming audit modules.
     */
    public function __invoke(string $title): Response
    {
        return Inertia::render('Shared/EmptyPage', [
            'title' => $title,
        ]);
    }
}
