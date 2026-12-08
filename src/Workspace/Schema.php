<?php
declare(strict_types=1);
namespace App\Workspace;

final class Schema
{
    public static function get(): array
    {
        $statusTask=['new'=>'Nový','planned'=>'Naplánovaný','in_progress'=>'Rozpracovaný','waiting'=>'Čeká','done'=>'Dokončený','cancelled'=>'Zrušený'];
        $statusProject=['idea'=>'Nápad','planned'=>'Naplánováno','active'=>'Aktivní','paused'=>'Pozastaveno','done'=>'Dokončeno','cancelled'=>'Zrušeno','archived'=>'Archivováno'];
        $basic=['active'=>'Aktivní','archived'=>'Archivované'];
        $field=static fn(string $label,string $type='text',bool $required=false,array $options=[])=>compact('label','type','required','options');
        $title=$field('Název','text',true);$description=$field('Popis / obsah','textarea');
        $priority=$field('Priorita','select',false,[0=>'Bez priority',1=>'Nízká',2=>'Normální',3=>'Vysoká',4=>'Kritická']);
        $project=$field('Projekt','reference',false,['table'=>'projects']);$subject=$field('Předmět','reference',false,['table'=>'subjects']);
        $date=$field('Termín (celodenní)','date');
        $common=['title'=>$title,'description'=>$description];
        $schema = [
            'tasks'=>['title'=>'Úkoly','singular'=>'úkol','states'=>$statusTask,'fields'=>$common+['status'=>$field('Stav','select',false,$statusTask),'priority'=>$priority,'project_id'=>$project,'subject_id'=>$subject,'start_date'=>$field('Začátek','date'),'due_date'=>$date,'due_local'=>$field('Přesný termín (Praha)','datetime-local'),'due_occurrence'=>$field('Podzimní opakovaná hodina','select',false,['earlier'=>'První výskyt (letní čas)','later'=>'Druhý výskyt (zimní čas)']),'estimated_minutes'=>$field('Odhad v minutách','number')]],
            'notes'=>['title'=>'Poznámky','singular'=>'poznámku','states'=>$basic,'fields'=>['title'=>$field('Název (u rychlé myšlenky volitelný)'),'description'=>$description,'category_id'=>$field('Kategorie','reference',false,['table'=>'note_categories']),'project_id'=>$project,'subject_id'=>$subject,'task_id'=>$field('Úkol','reference',false,['table'=>'tasks']),'client_id'=>$field('Klient','reference',false,['table'=>'clients']),'period_id'=>$field('Studijní období','reference',false,['table'=>'study_periods']),'pinned'=>$field('Připnout','checkbox'),'processed'=>$field('Zpracováno','checkbox'),'status'=>$field('Stav','select',false,$basic)]],
            'projects'=>['title'=>'Projekty','singular'=>'projekt','states'=>$statusProject,'fields'=>$common+['summary'=>$field('Krátký popis'),'icon'=>$field('Ikona','select',false,['projects'=>'Projekt','orders'=>'Zakázka','school'=>'Studium','tasks'=>'Úkoly','notes'=>'Poznámky','calendar'=>'Kalendář','settings'=>'Technika']),'type'=>$field('Typ','select',false,['personal'=>'Soukromý','school'=>'Školní','order'=>'Zakázka']),'status'=>$field('Stav','select',false,$statusProject),'priority'=>$priority,'color'=>$field('Barva','color'),'client_id'=>$field('Klient','reference',false,['table'=>'clients']),'subject_id'=>$subject,'start_date'=>$field('Začátek','date'),'due_date'=>$date]],
            'study_periods'=>['title'=>'Studijní období','singular'=>'studijní období','states'=>$basic,'fields'=>$common+['start_date'=>$field('Začátek','date'),'end_date'=>$field('Konec','date'),'is_current'=>$field('Aktuální období','checkbox'),'status'=>$field('Stav','select',false,$basic)]],
            'subjects'=>['title'=>'Předměty','singular'=>'předmět','states'=>$basic,'fields'=>$common+['period_id'=>$field('Studijní období','reference',true,['table'=>'study_periods']),'abbreviation'=>$field('Zkratka'),'teacher'=>$field('Vyučující'),'color'=>$field('Barva','color'),'status'=>$field('Stav','select',false,$basic)]],
            'clients'=>['title'=>'Klienti','singular'=>'klienta','states'=>$basic,'fields'=>$common+['type'=>$field('Typ','select',false,['person'=>'Fyzická osoba','entrepreneur'=>'Podnikatel','company'=>'Firma']),'contact_name'=>$field('Kontaktní osoba'),'email'=>$field('E-mail','email'),'billing_email'=>$field('Fakturační e-mail','email'),'phone'=>$field('Telefon'),'website'=>$field('Web','url'),'street'=>$field('Ulice'),'city'=>$field('Město'),'postal_code'=>$field('PSČ'),'country'=>$field('Země (ISO)','text'),'company_id'=>$field('IČO'),'vat_id'=>$field('DIČ'),'vat_payer'=>$field('Klient je plátce DPH','checkbox'),'status'=>$field('Stav','select',false,$basic)]],
        ];
        foreach(['tasks','notes','projects']as$table)$schema[$table]['fields']['tags']=$field('Štítky (oddělené čárkou)');
        foreach(['projects','tasks']as$table)$schema[$table]['fields']['client_description']=$field('Text viditelný klientovi','textarea');
        foreach(['tasks','notes']as$table)$schema[$table]['fields']['client_visible']=$field('Viditelné klientovi (pouze u zakázky)','checkbox');
        return $schema;
    }
}
