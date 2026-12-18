<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;

final class LinkBatchCsv
{
    public const MAX_ROWS=100;
    public const MAX_BYTES=512000;

    public static function read(array $file): array
    {
        if (($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || ($file['size']??0)>self::MAX_BYTES) {
            throw new DomainException('Selecciona un CSV de hasta 500 KB.');
        }
        $stream=fopen($file['tmp_name'],'rb');
        if (!$stream) throw new DomainException('No se pudo abrir el CSV.');
        try {
            $first=fgets($stream);
            $headerLine=preg_replace('/^\xEF\xBB\xBF/','',$first?:'');
            $separator=str_contains($headerLine,';')?';':',';
            $header=array_map(static fn($value)=>strtolower(trim((string)$value)),str_getcsv(trim($headerLine),$separator,'"',''));
            if (!in_array($header,[['destino'],['destino','titulo']],true)) {
                throw new DomainException('Usa la cabecera destino,titulo. La columna titulo es opcional.');
            }
            $rows=[];$row=1;
            while (($values=fgetcsv($stream,null,$separator,'"',''))!==false) {
                $row++;
                if ($values===[null]) continue;
                if (count($values)!==count($header)) throw new DomainException('Revisa las columnas de la fila '.$row.'.');
                $name=trim((string)($values[1]??''));
                if (!mb_check_encoding($name,'UTF-8') || mb_strlen($name)>120 || preg_match('/[\x00-\x1f\x7f]/',$name)) {
                    throw new DomainException('El título de la fila '.$row.' debe estar en UTF-8 y tener hasta 120 caracteres.');
                }
                try {
                    $url=ShortLinks::destination(trim((string)$values[0]));
                } catch (DomainException $error) {
                    throw new DomainException('Fila '.$row.'. '.$error->getMessage());
                }
                if (count($rows)>=self::MAX_ROWS) throw new DomainException('Cada lote admite hasta '.self::MAX_ROWS.' filas.');
                $rows[]=['row'=>$row,'title'=>$name,'destination'=>$url];
            }
            if (!$rows) throw new DomainException('El CSV no contiene destinos.');
            return $rows;
        } finally {
            fclose($stream);
        }
    }
}
