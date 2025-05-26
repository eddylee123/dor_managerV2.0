<?php


namespace app\api\service\external;


use app\api\library\constant\commonConstant;
use app\api\library\Kww;
use app\api\model\record\CheckinOther;
use app\api\model\record\CheckinRecord;
use app\api\model\record\Visitor;
use app\api\service\BaseService;
use app\api\service\user\CheckinService;
use app\constant\Sys;
use think\Db;
use think\Exception;

class NormalService extends BaseService
{
    protected $checkinModel;
    protected $visitorModel;
    protected $checkinOther;

    public function __construct()
    {
        $this->checkinModel = new CheckinRecord();
        $this->visitorModel = new Visitor();
        $this->checkinOther = new CheckinOther();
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
        //申请判断
        $this->check($param['empNo']);

        $data = [
            'PERSON_ID' => $param['empNo'],
            'PRE_CHECKIN_DATE' => datetime($param['beginTime'] / 1000),
            'PRE_CHECKOUT_DATE' => isset($param['endTime']) ? date('Y-m-d 23:59:59', $param['endTime'] / 1000) : null,
            'PERSON_TYPE' => 'BASE_PERSON',
            'STATE' => $param['state'] ?? 'WAIT_CHECKIN',
            'ORG_ID' => $param['orgId'],
            'REMARK' => $param['remark'],
        ];

        $rs = $this->checkinModel->allowField(true)->save($data);

        if ($rs === false) {
            app_exception('处理失败');
        }
        //微信消息通知
        $emp = (new CheckinService())->getEmpCache($param['empNo']);
        $sendPar = [
            'thing1' => '宿舍管理(基地)',   //宿管名称
            'empNum' => $param['empNo'],   //流程名称
            'character_string2' => 'A-110',  //房号
            'thing3' => $emp['name'] ?? '',     //名字
            'phone_number4' => $emp['phone'] ?? '',    //电话
        ];
        $rs1 = Kww::sendMsg($sendPar);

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
        $other = [];
        try {
            foreach ($param['tableData'] as $item) {
//            $this->check($item['empNo']);

                if ($param['personType'] == 'TEMP_PERSON') {
                    //访客
                    //写入访客信息
                    $visitData = [
                        'USERNAME' => $item['username'],
                        'ID_CARD' => $item['idCard'],
                        'TEL' => $item['tel'],
                        'SEX' => $item['sex'],
                        'ADDRESS' => $item['address'] ?? '',
                        'SOURCE' => $item['source'] ?? '',
                        'CREATE_TIME' => date('Y-m-d H:i:s'),
                    ];
                    //是否存在旧记录
                    $visitInfo = $this->visitorModel
                        ->where('ID_CARD', $item['idCard'])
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
                    $checkinData = [
                        'PERSON_ID' => $visitId,
                        'PRE_CHECKIN_DATE' => datetime($item['beginTime'] / 1000),
                        'PRE_CHECKOUT_DATE' => isset($item['endTime']) ? date('Y-m-d 23:59:59', $item['endTime'] / 1000) : null,
                        'PERSON_TYPE' => 'TEMP_PERSON',
                        'STATE' => 'WAIT_CHECKIN',
                        'ORG_ID' => $param['orgId'],
                        'REMARK' => $param['remark'],
                    ];
                    $checkId = $this->checkinModel->insertGetId($checkinData);
                    if (!$checkId) {
                        throw new Exception('住宿申请失败');
                    }
                    $otherBase = ['CHECKIN_ID' => $checkId];
                    $other[] = array_merge($otherBase,$this->getOtherField('amount', $param['amount'] * 100));
                    $other[] = array_merge($otherBase,$this->getOtherField('isPaper', $param['isPaper']));
                    $other[] = array_merge($otherBase,$this->getOtherField('fiRemark', $param['fiRemark']));
                } else {
                    //员工
                    $checkinData = [
                        'PERSON_ID' => $item['empNo'] ?? '',
                        'PRE_CHECKIN_DATE' => datetime($item['beginTime'] / 1000),
                        'PRE_CHECKOUT_DATE' => isset($item['endTime']) ? date('Y-m-d 23:59:59', $item['endTime'] / 1000) : null,
                        'PERSON_TYPE' => 'BASE_PERSON',
                        'STATE' => 'WAIT_CHECKIN',
                        'ORG_ID' => $param['orgId'],
                        'REMARK' => $param['remark'],
                    ];
                    $checkId = $this->checkinModel->insertGetId($checkinData);
                    if (!$checkId) {
                        throw new Exception('住宿申请失败');
                    }
                    $other[] = array_merge(['CHECKIN_ID' => $checkId],
                        $this->getOtherField('roomType', $param['roomType']));
                }
            }
            $rsO = $this->checkinOther->saveAll($other);
            if ($rsO === false) {
                throw new Exception('住宿详情新增失败');
            }
            Db::commit();
            return true;
        } catch (Exception $e) {
            Db::rollback();
            app_exception($e->getMessage());
        }

        return true;
    }

    protected function getOtherField($field, $value)
    {
        $fieldMap = Sys::OtherFieldMap;
        $row =  $fieldMap[$field] ?? [
            'SHOW_NAME' => '',
            'FIELD_NAME' => '',
            'FIELD_VALUE' => '',
        ];
        $row['FIELD_VALUE'] = $value;

        return $row;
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
            ->whereNotIn('STATE', ['CHECKOUT','CANCEL'])
            ->value('STATE');
        if (!empty($infoR)) {
            if ($infoR == 'WAIT_CHECKIN') {
                app_exception('您已申请住宿，请勿重复申请');
            } else {
                app_exception('您当前已办理入住');
            }
        }
        return [];
    }

    public function changeInfo(string $empNo)
    {
        $info = $this->checkinModel
            ->where('PERSON_ID',$empNo)
            ->whereIn('STATE', ['CHECKIN','WAIT_CHANGE'])
            ->field('ID,PERSON_ID,STATE,ORG_ID')
            ->find();
        if (empty($info)) {
            app_exception('您当前未办理入住');
        }
        if ($info['STATE'] == 'WAIT_CHANGE') {
            app_exception('您已申请换宿，请耐心等待');
        }
        //基地id转换
        $orgList = array_flip(commonConstant::Org2Code);
        $info['ORG_ID'] = $orgList[$info['ORG_ID']] ?? '10';
        return $info;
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
        is_numeric($param['beginTime']) && $param['beginTime'] = datetime($param['beginTime'] / 1000);
        $data = [
            'STATE' => $param['state'],
            'REMARK' => $param['remark'],
            'PRE_CHECKIN_DATE' => $param['beginTime'],
        ];
        $rs = $info->save($data);
        if ($rs === false) {
            app_exception('更新异常');
        }

        return true;
    }

}