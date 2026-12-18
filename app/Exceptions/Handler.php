<?php

namespace App\Exceptions;

use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Symfony\Component\HttpKernel\Exception\HttpException;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array
     */
    protected $dontFlash = [
        'current_password',
        'identity_number',
        'kitchen_receiver_identity',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->renderable(function (HttpException $e, $request) {
            if ($e->getStatusCode() === 419 && !$request->expectsJson()) {
                Toastr::warning('Sorry, Seems the page has expired. Please login again', 'Warning');
                return redirect()->route('home');
            }
        });
    }
}
