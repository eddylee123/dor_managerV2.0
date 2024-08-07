<?php


namespace app\api\service\external;


use app\api\model\record\CheckinRecord;
use app\api\service\BaseService;

class NormalService extends BaseService
{
    protected $checkinModel;

    public function __construct()
    {
        $this->checkinModel = new CheckinRecord();
    }

    public function isCheckin(string $empNo)
    {
        $is = $this->checkinModel
            ->where('PERSON_ID',$empNo)
            ->where('STATE','CHECKIN')
            ->value('ID');

        return ['CHECKIN'=>!empty($is)];
    }

}