<?php


namespace app\api\service\external;


use app\api\model\record\CheckinApply;
use app\api\model\record\CheckinRecord;
use app\api\service\BaseService;

class NormalService extends BaseService
{
    protected $checkinModel;
    protected $applyModel;

    public function __construct()
    {
        $this->checkinModel = new CheckinRecord();
        $this->applyModel = new CheckinApply();
    }

    public function isCheckin(string $empNo)
    {
        $is = $this->checkinModel
            ->where('PERSON_ID',$empNo)
            ->where('STATE','CHECKIN')
            ->value('ID');

        return ['CHECKIN'=>!empty($is)];
    }

    public function toCheckin(array $param)
    {
        $infoA = $this->applyModel
            ->where('PERSON_ID',$param['empNum'])
            ->where('STATUS', 'NODO')
            ->value('ID');
        if ($infoA) {
            app_exception('请勿重复申请');
        }
        $infoR = $this->checkinModel
            ->where('PERSON_ID',$param['empNum'])
            ->where('STATE', 'CHECKIN')
            ->value('ID');
        if ($infoR) {
            app_exception('您当前已入住');
        }
        $data = [
            'PERSON_ID' => $param['empNum'],
            'CHECKIN_DATE' => $param['beginTime'],
            'CHECKOUT_DATE' => date('Y-m-d 23:59:59', strtotime($param['endTime'])),
            'PERSON_TYPE' => 'BASE_PERSON',
            'STATE' => 'NODO',
            'ORG_ID' => $param['orgId'],
            'ROOM_TYPE' => $param['roomType'],
        ];

        $rs = $this->applyModel->allowField(true)->save($data);
        if ($rs === false) {
            app_exception('住宿申请失败');
        }

        return true;
    }

}