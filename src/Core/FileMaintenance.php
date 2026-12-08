<?php
declare(strict_types=1);
namespace App\Core;
final class FileMaintenance
{
    public function __construct(private Database $db,private string $root,private string $pdfDirectory){}
    public function clean(bool $apply=false,?int $now=null):array
    {
        $cutoff=($now??time())-7*86400;$candidates=0;$removed=0;$public=realpath($this->root.'/public');
        foreach([[$this->pdfDirectory,'pdf'],[$this->root.'/storage/pdf-cache','cache']]as[$directory,$kind]){
            $base=realpath($directory);if(!$base)continue;
            if($public&&str_starts_with(strtolower($base).DIRECTORY_SEPARATOR,strtolower($public).DIRECTORY_SEPARATOR))throw new \RuntimeException('Maintenance cannot operate inside public.');
            foreach(new \DirectoryIterator($base)as$file){
                if($file->isDot()||$file->isLink()||!$file->isFile()||$file->getMTime()>=$cutoff)continue;
                $name=$file->getFilename();$path=$file->getPathname();
                if($kind==='pdf'){
                    if(!preg_match('/\A([a-f0-9]{48})\.pdf\z/D',$name,$m))continue;
                    if($this->db->one('SELECT id FROM invoices WHERE pdf_key=? LIMIT 1',[$m[1]])||$this->db->one('SELECT id FROM invoice_corrections WHERE pdf_key=? LIMIT 1',[$m[1]]))continue;
                }elseif(!preg_match('/\A[a-zA-Z0-9._-]+\.tmp\z/D',$name))continue;
                $candidates++;
                // Recheck resolved location, type and age immediately before removal.
                if($apply&&realpath(dirname($path))===$base&&!is_link($path)&&is_file($path)&&filemtime($path)<$cutoff){if(!unlink($path))throw new \RuntimeException('System file cleanup failed.');$removed++;}
            }
        }
        return ['dry_run'=>!$apply,'candidates'=>$candidates,'removed'=>$removed,'grace_days'=>7];
    }
}
