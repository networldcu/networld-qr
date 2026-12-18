<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Services\PlatformDomains;
use App\Services\AccountUsage;
use App\Services\LinkAccess;
use PDO;

final class DashboardController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $db = Database::connection();
        $id = (int)$user['id'];
        $usage=AccountUsage::current($db,$user);
        $this->render('dashboard/index',compact('user','usage')+['title'=>'Panel']);
    }
}
