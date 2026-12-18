<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\Controller;
use App\Core\Database;
final class HomeController extends Controller
{
    public function index(): void
    {
        if (!empty($_SESSION['user'])) $this->redirect('/dashboard');
        $this->render('home',['title'=>'QR y enlaces']);
    }
}
