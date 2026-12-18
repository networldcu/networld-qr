<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Security;
use App\Services\Branding;
use App\Services\ShortLinks;
use DomainException;

final class BrandingController extends Controller
{
    public function index(): void
    {
        $this->requireAdmin();
        $this->render('admin/branding',['title'=>'Identidad y portada','identity'=>Branding::current()]);
    }

    public function save(): void
    {
        $admin=$this->requireAdmin();
        Security::verifyCsrf();
        $values=[
            'name'=>$this->post('brand_name'),'accent'=>$this->post('brand_accent'),
            'title'=>$this->post('landing_title'),'intro'=>$this->post('landing_intro'),
        ];
        $db=Database::connection();
        $filePath=null;
        try {
            if ($values['name']===''||mb_strlen($values['name'])>80||
                mb_strlen($values['title'])>90||mb_strlen($values['intro'])>350||
                !preg_match('/^#[0-9a-f]{6}$/iD',$values['accent'])) {
                throw new DomainException('Revisa el nombre, el texto de portada y el color.');
            }
            $file=$_FILES['brand_logo']??[];
            if (($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE) {
                if (($file['error']??1)!==UPLOAD_ERR_OK||(int)$file['size']>1048576) {
                    throw new DomainException('El logotipo admite hasta 1 MB.');
                }
                $mime=(new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
                $types=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'];
                $size=@getimagesize($file['tmp_name']);
                if (!isset($types[$mime])||!$size||max($size[0],$size[1])>2048) {
                    throw new DomainException('Sube un PNG, JPG o WebP válido de hasta 2048 × 2048 píxeles.');
                }
                $root=dirname(__DIR__,2).'/public';
                $dir=$root.'/uploads/brand';
                if (!is_dir($dir) && !mkdir($dir,0755,true) && !is_dir($dir)) {
                    throw new \RuntimeException('No se pudo preparar el directorio.');
                }
                $path='/uploads/brand/'.bin2hex(random_bytes(16)).'.'.$types[$mime];
                $filePath=$root.$path;
                if (!move_uploaded_file($file['tmp_name'],$filePath)) {
                    throw new \RuntimeException('No se pudo guardar el logotipo.');
                }
                $values+=['logo'=>$path,'logo_width'=>$size[0],'logo_height'=>$size[1],'logo_type'=>$mime];
            } elseif (isset($_POST['remove_logo'])) {
                $values+=['logo'=>'','logo_width'=>'','logo_height'=>'','logo_type'=>''];
            }
            $db->beginTransaction();
            Branding::save($db,$values);
            ShortLinks::audit($db,(int)$admin['id'],'admin.branding_updated','system',0,[]);
            $db->commit();
            $filePath=null;
            $this->flash('success','Identidad y portada actualizadas.');
        } catch (DomainException $error) {
            $this->flash('warning',$error->getMessage());
        } catch (\Throwable $error) {
            error_log('[NETWORLD QR] Identidad: '.$error->getMessage());
            $this->flash('danger','No se pudo guardar la identidad.');
        } finally {
            if ($db->inTransaction()) $db->rollBack();
            if ($filePath!==null && is_file($filePath)) @unlink($filePath);
        }
        $this->redirect('/admin/identidad');
    }

    public function manifest(): void
    {
        $brand=Branding::current();
        $base=json_decode((string)file_get_contents(dirname(__DIR__,2).'/public/app/manifest.webmanifest'),true,512,JSON_THROW_ON_ERROR);
        $base['name']=$brand['name'];
        $base['short_name']=mb_substr($brand['name'],0,24);
        $base['theme_color']=$brand['accent'];
        if ($brand['logo'] && (int)$brand['logo_width']>=192 && $brand['logo_width']===$brand['logo_height']) {
            $base['icons']=[[
                'src'=>$brand['logo'],'sizes'=>$brand['logo_width'].'x'.$brand['logo_height'],
                'type'=>$brand['logo_type'],'purpose'=>'any',
            ]];
        }
        header('Content-Type: application/manifest+json; charset=utf-8');
        echo json_encode($base,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    }
}
