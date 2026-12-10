<?php

declare(strict_types=1);

class HomeController extends BaseController
{
    public function index(): void
    {
        $this->render('home_view', [
            'pageTitle' => 'Welcome',
            'hideShell' => true,
            'loggedIn' => Session::isLoggedIn(),
        ]);
    }
}
