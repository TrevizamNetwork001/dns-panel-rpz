<?php

namespace App\Http\Controllers;

use App\Models\Empresa;
use App\Models\EmpresaDomainException;
use App\Services\CompanyRpzExceptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmpresaExceptionController extends Controller
{
    public function index(Empresa $empresa): View
    {
        $exceptions = EmpresaDomainException::where('empresa_id', $empresa->id)->orderBy('dominio')->paginate(50);

        return view('empresas.exceptions', compact('empresa', 'exceptions'));
    }

    public function store(Request $request, Empresa $empresa, CompanyRpzExceptions $exceptions): RedirectResponse
    {
        $data = $request->validate(['dominio' => ['required', 'string', 'max:253'], 'motivo' => ['nullable', 'string', 'max:255']]);
        $exceptions->create($empresa, $data['dominio'], $data['motivo'] ?? null);

        return redirect()->route('empresas.exceptions.index', $empresa)->with('status', 'Exceção adicionada para esta empresa.');
    }

    public function destroy(Empresa $empresa, EmpresaDomainException $exception, CompanyRpzExceptions $exceptions): RedirectResponse
    {
        $exceptions->remove($empresa, $exception->id);

        return redirect()->route('empresas.exceptions.index', $empresa)->with('status', 'Exceção removida.');
    }
}
