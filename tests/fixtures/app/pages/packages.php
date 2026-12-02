<?php
// optional packages, used directly: pipe/request and pipe/response
response()->json(['method' => request()->method(), 'json' => request()->json(), 'id' => request()->get('id')], 201)->send();
