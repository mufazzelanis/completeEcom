<?php

namespace App\Http\Controllers;

use App\Support\Avatar;
use Illuminate\Http\Request;

/** A signed-in person's own photo: customers on My Profile, staff on Admin → My profile. */
class ProfilePhotoController extends Controller
{
    public function store(Request $request)
    {
        $request->validate(['photo' => Avatar::RULES], ['photo.*' => 'Please choose a JPG or PNG photo of up to 8 MB.']);
        Avatar::save($request->user(), $request->file('photo'));

        return response()->json(['message' => 'Photo saved.', 'url' => $request->user()->photo_url]);
    }

    public function destroy(Request $request)
    {
        Avatar::remove($request->user());

        return response()->json(['message' => 'Photo removed.', 'url' => null]);
    }
}
