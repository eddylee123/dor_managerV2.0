<?php


namespace app\api\service\external;


use app\api\model\record\CheckinRecord;
use app\api\model\record\Visitor;
use app\api\service\BaseService;
use think\Db;
use think\Exception;

class NormalService extends BaseService
{
    protected $checkinModel;
    protected $visitorModel;

    public function __construct()
    {
        $this->checkinModel = new CheckinRecord();
        $this->visitorModel = new Visitor();
    }

    public function isCheckin(string $empNo)
    {
        $is = $this->checkinModel
            ->where('PERSON_ID',$empNo)
            ->whereIn('STATE',['CHECKIN','WAIT_CHECKOUT'])
            ->value('ID');

        return ['CHECKIN'=>!empty($is)];
    }

    public function toCheckin(array $param)
    {
        is_numeric($param['beginTime']) && $param['beginTime'] = datetime($param['beginTime'] / 1000);
        if ($param['state']  == 'WAIT_CHANGE') {
            //换宿处理
            $check = $this->checkinModel
                ->where('PERSON_ID',$param['empNo'])
                ->where('STATE','CHECKIN')
                ->find();
            if (empty($check)) {
                app_exception('入住信息异常');
            }
            $data = [
                'STATE' => 'WAIT_CHANGE',
                'PRE_CHECKIN_DATE' => $param['beginTime'],
            ];
            $rs = $check->save($data);

        } else {
            //申请判断
            $this->check($param['empNo']);

            $data = [
                'PERSON_ID' => $param['empNo'],
                'PRE_CHECKIN_DATE' => $param['beginTime'],
                'PERSON_TYPE' => 'BASE_PERSON',
                'STATE' => $param['state'] ?? 'WAIT_CHECKIN',
                'ORG_ID' => $param['orgId'],
                'REMARK' => $param['remark'],
            ];
            if (!empty($param['endTime'])) {
                is_numeric($param['endTime']) && $param['endTime'] = datetime($param['endTime'] / 1000);
                $data['PRE_CHECKOUT_DATE'] = date('Y-m-d 23:59:59', strtotime($param['endTime']));
            }

            $rs = $this->checkinModel->allowField(true)->save($data);
        }
        if ($rs === false) {
            app_exception('处理失败');
        }

        return true;
    }

    /**
     * 批量申请住宿
     * @param array $param
     * @return true
     * DateTime: 2025/4/10 14:28
     */
    public function toCheckinMulti(array $param)
    {
        Db::startTrans();
        $data = [];
        try {
            $other = $param['personType'] == 'BASE_PERSON' ? $param['baseData'] : $param['tempData'];

            foreach ($other as $item) {
//            $this->check($item['empNo']);

                if ($param['personType'] == 'TEMP_PERSON') {
                    //访客
                    //写入访客信息
                    $visitData = [
                        'USERNAME' => $item['textField_m99jrqbh'],
                        'ID_CARD' => $item['textField_m99jrqbg'],
                        'TEL' => $item['textField_m99jrqbj'],
                        'SEX' => $item['selectField_m99jrqbi'],
                        'ADDRESS' => $item['textField_m99jrqbq'],
                        'SOURCE' => $item['textField_m99jrqbk'],
                        'CREATE_TIME' => date('Y-m-d H:i:s'),
                    ];
                    //是否存在旧记录
                    $visitInfo = $this->visitorModel
                        ->where('ID_CARD', $item['textField_m99jrqbg'])
                        ->find();
                    if (!empty($visitInfo)) {
                        $rs1 = $visitInfo->save($visitData);
                        if (!$rs1) {
                            throw new Exception('访客信息操作失败');
                        }
                        $visitId = $visitInfo['ID'];
                    } else {
                        $visitId = $this->visitorModel->insertGetId($visitData);
                    }
                    //访客
                    $data[] = [
                        'PERSON_ID' => $visitId,
                        'CHECKIN_DATE' => datetime($item['dateField_m99jrqbl'] / 1000),
                        'CHECKOUT_DATE' => isset($item['dateField_m99jrqbm']) ? date('Y-m-d 23:59:59', $item['dateField_m99jrqbm'] / 1000) : null,
                        'PERSON_TYPE' => 'TEMP_PERSON',
                        'STATE' => 'WAIT_CHECKIN',
                        'ORG_ID' => $param['orgId'],
//                        'ROOM_TYPE' => $item['selectField_m99jrqbo'],
                    ];
                } else {
                    //员工
                    $data[] = [
                        'PERSON_ID' => $item['textField_m99jrqb6'] ?? '',
                        'CHECKIN_DATE' => datetime($item['dateField_m99jrqbb'] / 1000),
                        'CHECKOUT_DATE' => isset($item['dateField_m99jrqbc']) ? date('Y-m-d 23:59:59', $item['dateField_m99jrqbc'] / 1000) : null,
                        'PERSON_TYPE' => 'BASE_PERSON',
                        'STATE' => 'WAIT_CHECKIN',
                        'ORG_ID' => $param['orgId'],
//                        'ROOM_TYPE' => $item['selectField_m99jrqbf'] ?? '',
                    ];
                }


            }

            if (empty($data)) {
                throw new Exception('住宿申请数据异常');
            }
            $rs = $this->checkinModel->saveAll($data);
            if ($rs === false) {
                throw new Exception('住宿申请失败');
            }
            Db::commit();
            return true;
        } catch (Exception $e) {
            Db::rollback();
            app_exception($e->getMessage());
        }

        return true;
    }

    public function toCheckout(array $param)
    {
        $check = $this->checkinModel
            ->where('PERSON_ID',$param['empNo'])
            ->where('STATE','CHECKIN')
            ->find();
        if (empty($check)) {
            app_exception('入住信息异常');
        }
        $data = [
            'STATE' => 'WAIT_CHECKOUT',
            'FLOW_ID' => $param['flowId'],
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

    public function updateCheckin(array $param)
    {
        $info = $this->checkinModel
            ->where('PERSON_ID',$param['empNo'])
            ->where('STATE', '=', 'CHECKIN')
            ->find();
        if (empty($info)) {
            app_exception('入住信息异常');
        }
        $rs = $info->save(['STATE'=>$param['state']]);
        if ($rs === false) {
            app_exception('更新异常');
        }

        return true;
    }

}