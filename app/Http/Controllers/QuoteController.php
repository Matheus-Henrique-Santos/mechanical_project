<?php

namespace App\Http\Controllers;

use App\Models\Quote;
use App\Quotes\QuotePdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;

class QuoteController extends Controller
{
    public function index(): View
    {
        return view('quotes.index');
    }

    /**
     * Bound through the workshop scope: another workshop's quote is a 404.
     */
    public function show(Quote $quote): View
    {
        return view('quotes.show', ['quote' => $quote]);
    }

    public function pdf(Quote $quote, QuotePdf $pdf): Response
    {
        return response($pdf->render($quote), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdf->filename($quote).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
