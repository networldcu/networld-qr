<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Security;
use App\Services\LinkBatchCsv;
use App\Services\LinkAccess;
use App\Services\PlatformDomains;
use App\Services\QrRecords;
use App\Services\ShortLinks;
use DomainException;

final class LinkBatchController extends Controller
{
    private const PATH='/enlaces/lotes';
    private const TEMPLATES=[
        'classic'=>['Clásica','#111827','#ffffff','square'],
        'corporate'=>['Corporativa','#12305a','#ffffff','rounded'],
        'ocean'=>['Océano','#075985','#f0f9ff','rounded'],
        'violet'=>['Violeta','#5b21b6','#faf5ff','rounded'],
    ];

    public function index(): void
    {
        $user=$this->requireAuth();
        $db=Database::connection();
        $query=$db->prepare('SELECT id,name FROM qr_campaigns WHERE user_id=? ORDER BY name,id');
        $query->execute([$user['id']]);
        $campaigns=$query->fetchAll();
        $query=$db->prepare('SELECT b.public_id,b.created_at,COUNT(i.source_row) rows_count FROM link_batches b
            JOIN link_batch_items i ON i.batch_id=b.id WHERE b.user_id=?
            GROUP BY b.id,b.public_id,b.created_at ORDER BY b.id DESC LIMIT 30');
        $query->execute([$user['id']]);
        $this->render('links/batches',[
            'title'=>'Creación por lotes','features'=>LinkAccess::forUser($db,$user),'campaigns'=>$campaigns,
            'templates'=>self::TEMPLATES,'batches'=>$query->fetchAll(),'batchToken'=>bin2hex(random_bytes(12)),
            'platformSettings'=>PlatformDomains::settings($db),
        ]);
    }

    public function create(): void
    {
        Security::verifyCsrf();
        $user=$this->requireAuth();
        $userId=(int)$user['id'];
        $db=Database::connection();
        $public=$this->post('batch_token');
        if (!preg_match('/^[a-f0-9]{24}$/D',$public)) {
            $this->flash('warning','Vuelve a abrir el formulario del lote.');
            $this->redirect(self::PATH);
        }
        try {
            $db->beginTransaction();
            QrRecords::lockOwner($db,$userId);
            $query=$db->prepare('SELECT id FROM link_batches WHERE public_id=? AND user_id=?');
            $query->execute([$public,$userId]);
            if ($query->fetchColumn()) {
                $db->commit();
                $this->redirect(self::PATH.'/'.$public);
            }
            $rows=LinkBatchCsv::read($_FILES['batch_csv']??[]);
            $origin=PlatformDomains::defaultOrigin($db);
            $features=LinkAccess::forUser($db,$user);
            $query=$db->prepare('SELECT COUNT(*) FROM short_links WHERE user_id=? AND deleted_at IS NULL');
            $query->execute([$userId]);
            if ($features['max_links']!==null && (int)$query->fetchColumn()+count($rows)>(int)$features['max_links']) {
                throw new DomainException('La cuota disponible de enlaces es menor que el tamaño del lote.');
            }
            $campaignId=(int)($_POST['campaign_id']??0)?:null;
            if ($campaignId!==null) {
                $query=$db->prepare('SELECT id FROM qr_campaigns WHERE id=? AND user_id=? FOR UPDATE');
                $query->execute([$campaignId,$userId]);
                if (!$query->fetchColumn()) throw new DomainException('Elige una campaña de tu cuenta.');
            }
            $makeQr=isset($_POST['make_qr']);
            $design=null;
            if ($makeQr) {
                if (!$features['qr_from_link']) throw new DomainException('Tu cuenta no incluye la creación de QR desde enlaces.');
                $usage=QrRecords::limits($db,$user);
                if ($usage['static']+count($rows)>$usage['max_static']) {
                    throw new DomainException('La cuota disponible de QR estáticos es menor que el tamaño del lote.');
                }
                $template=($user['role']==='admin'||$user['can_design'])?$this->post('template'):'classic';
                if (!isset(self::TEMPLATES[$template])) throw new DomainException('Selecciona una plantilla de QR.');
                [, $foreground,$background,$modules]=self::TEMPLATES[$template];
                $design=['template'=>$template,'foreground'=>$foreground,'background'=>$background,'eye_color'=>$foreground,
                    'module_style'=>$modules,'eye_style'=>$modules==='square'?'square':'rounded'];
            }
            $db->prepare('INSERT INTO link_batches (public_id,user_id) VALUES (?,?)')->execute([$public,$userId]);
            $batch=(int)$db->lastInsertId();
            $save=$db->prepare('INSERT INTO link_batch_items (batch_id,source_row,link_id,qr_id) VALUES (?,?,?,?)');
            $app=require dirname(__DIR__,2).'/config/app.php';
            foreach ($rows as $row) {
                $link=ShortLinks::create($db,$userId,$campaignId,$origin,$row['title'],$row['destination']);
                $qrId=null;
                if ($design!==null) {
                    $short=ShortLinks::url($link,$app['url'],qr: true);
                    $qr=QrRecords::insert($db,$userId,$campaignId,$row['title']?:$link['code'],'url','static',null,
                        json_encode(['content'=>$short,'data'=>['content'=>$short]],JSON_THROW_ON_ERROR),$design);
                    ShortLinks::registerQrRoute($db, $link['id']);
                    $qrId=$qr['id'];
                }
                $save->execute([$batch,$row['row'],$link['id'],$qrId]);
            }
            ShortLinks::audit($db,$userId,'link.batch_created','link_batch',$batch,['links'=>count($rows),'qr'=>$makeQr?count($rows):0]);
            $db->commit();
            $this->flash('success','Lote guardado.');
        } catch (DomainException $error) {
            if ($db->inTransaction()) $db->rollBack();
            $this->flash('warning',$error->getMessage());
            $this->redirect(self::PATH);
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        $this->redirect(self::PATH.'/'.$public);
    }

    public function show(string $public): void
    {
        $user=$this->requireAuth();
        $db=Database::connection();
        $query=$db->prepare('SELECT i.source_row,l.title,l.destination,l.code,l.deleted_at,g.hostname,q.public_id qr_public_id,q.payload_json,q.design_json
            FROM link_batches b JOIN link_batch_items i ON i.batch_id=b.id JOIN short_links l ON l.id=i.link_id
            ' . PlatformDomains::LINK_JOIN . '
            LEFT JOIN qr_codes q ON q.id=i.qr_id AND q.deleted_at IS NULL
            WHERE b.public_id=? AND b.user_id=? ORDER BY i.source_row');
        $query->execute([$public,$user['id']]);
        $rows=$query->fetchAll();
        if (!$rows) {
            http_response_code(404);
            exit('Lote no encontrado.');
        }
        $this->render('links/batch-result',[
            'title'=>'Resultado del lote','rows'=>$rows,'batchPublic'=>$public,
            'advancedDesign'=>$user['role']==='admin'||(bool)$user['can_design'],
        ]);
    }

    public function sample(): void
    {
        $this->requireAuth();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="plantilla-enlaces.csv"');
        echo "destino,titulo\r\nhttps://ejemplo.com/catalogo,Catálogo\r\nhttps://ejemplo.com/contacto,Contacto\r\n";
    }
}
