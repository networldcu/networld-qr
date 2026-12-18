<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Security;
use App\Services\LegalDocuments;

final class LegalController extends Controller
{
    public function terms(): void { $this->show('terms'); }
    public function privacy(): void { $this->show('privacy'); }

    private function show(string $key): void
    {
        $docs=LegalDocuments::all();
        $doc=$docs[$key];
        $this->render('legal/show',['title'=>$doc['title'],'document'=>$doc,'documentType'=>$key]);
    }

    public function acceptForm(): void
    {
        $user=$this->requireAuth();
        $docs=LegalDocuments::all();
        $this->render('legal/accept',['title'=>'Aceptar documentos legales','documents'=>$docs,'user'=>$user]);
    }

    public function accept(): void
    {
        $user=$this->requireAuth(); Security::verifyCsrf();
        if (($_POST['accept_legal']??'')!=='1') {
            $this->flash('danger','Debes aceptar los Términos y condiciones y la Política de privacidad para continuar.');
            $this->redirect('/legal/accept');
        }
        $docs=LegalDocuments::all();
        $pdo=Database::connection();
        $pdo->prepare('UPDATE users SET terms_accepted_at=UTC_TIMESTAMP(),terms_version=?,privacy_accepted_at=UTC_TIMESTAMP(),privacy_version=? WHERE id=?')
            ->execute([$docs['terms']['version'],$docs['privacy']['version'],$user['id']]);
        $pdo->prepare('INSERT INTO audit_logs(actor_user_id,action,entity_type,entity_id,details_json) VALUES(?,?,?,?,?)')
            ->execute([$user['id'],'legal.documents_accepted','user',$user['id'],json_encode(['terms_version'=>$docs['terms']['version'],'privacy_version'=>$docs['privacy']['version']],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
        $this->flash('success','Aceptación registrada. Ya puedes continuar utilizando NETWORLD QR.');
        $this->redirect('/dashboard');
    }
}
