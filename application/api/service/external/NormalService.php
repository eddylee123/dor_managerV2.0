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
        //申请判断
        $this->check($param['empNo']);

        $data = [
            'PERSON_ID' => $param['empNo'],
            'CHECKIN_DATE' => $param['beginTime'],
            'CHECKOUT_DATE' => !empty($param['endTime']) ?
                date('Y-m-d 23:59:59', strtotime($param['endTime'])) : null,
            'PERSON_TYPE' => 'BASE_PERSON',
            'STATE' => 'WAIT_CHECKIN',
            'ORG_ID' => $param['orgId'],
//            'ROOM_TYPE' => $param['roomType'],
        ];

        $rs = $this->checkinModel->allowField(true)->save($data);
        if ($rs === false) {
            app_exception('住宿申请失败');
        }

        return true;
    }

    public function toCheckout(array $param)
    {
        $check = $this->checkinModel
            ->where('PERSON_ID',$param['EMP_NO'])
            ->where('STATE','CHECKIN')
            ->find();
        if (empty($check)) {
            app_exception('入住信息异常');
        }
        $data = [
            'STATE' => 'WAIT_CHECKOUT',
            'FLOW_ID' => $param['FLOW_ID'],
        ];
        $rs = $check->save($data);

        if ($rs === false) {
            app_exception('退宿申请失败');
        }

        return true;
    }

    public function check(string $empNo)
    {
        $infoR = $this->checkinModel
            ->where('PERSON_ID',$empNo)
            ->where('STATE', '<>', 'CHECKOUT')
            ->value('STATE');
        if (!empty($infoR)) {
            if ($infoR == 'WAIT_CHECKIN') {
                app_exception('您已申请住宿，请勿重复申请');
            } else {
                app_exception('您当前已办理入住');
            }
        }
        return true;
    }

}