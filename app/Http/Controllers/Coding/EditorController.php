<?php

namespace App\Http\Controllers\Coding;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

class EditorController extends Controller
{
    public function index(): View
    {
        return view('editor.index', ['exercises' => require resource_path('live-code/editor-demos.php')]);
    }
}
