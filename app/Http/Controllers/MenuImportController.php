<?php

namespace App\Http\Controllers;

use App\Models\MenuCategory;
use App\Models\ServingOption;
use App\Services\MenuImport;
use Illuminate\Http\Request;

class MenuImportController
{
    public function show()
    {
        return view('admin.menu-import', [
            'categories' => MenuCategory::orderBy('name_en')->get(),
            'servingOptions' => ServingOption::orderBy('name_en')->pluck('slug'),
        ]);
    }

    public function template()
    {
        return response()->download(resource_path('templates/morning-coffee-item-import.xlsx'));
    }

    public function store(Request $request, MenuImport $import)
    {
        $request->validate(['workbook' => 'required|file|extensions:xlsx|max:4096']);
        $count = $import->import($request->file('workbook')->getPathname());

        return redirect('/admin?tab=menu')->with('notice', trans_choice('{1} :count item imported.|[2,*] :count items imported.', $count));
    }
}
