<?php

declare(strict_types=1);

namespace Pages;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class AgreeController
{
    public function store(Request $request): Response
    {
        $given = $request->validate(['pages' => 'required|array|max:50', 'pages.*.id' => 'required|integer', 'pages.*.version' => 'required|integer|min:1']);
        Pages::agree($request->user(), $given['pages'], 'signin', Words::from($request));

        return response()->noContent();
    }
}
