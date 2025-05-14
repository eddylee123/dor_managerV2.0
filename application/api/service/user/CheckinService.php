<?php


namespace app\api\service\user;


use app\api\library\Kww;
use app\api\model\config\Config;
use app\api\model\config\SubsidyConfig;
use app\api\model\emp\EmpBaseInfo;
use app\api\model\fee\Action;
use app\api\model\place\Place;
use app\api\model\place\PlaceProp;
use app\api\model\record\CheckinOther;
use app\api\model\record\CheckinRecord;
use app\api\model\record\Visitor;
use app\api\model\view\LedgerRoom;
use app\api\service\api\CommonService;
use app\api\service\BaseService;
use app\api\service\fee\ElectricService;
use app\cache\BaseCache;
use app\constant\Sys;
use fast\Arr;
use think\Db;
use think\Exception;

class CheckinService extends BaseService
{
    protected $redis;
    protected $checkinModel;
    protected $placeModel;
    protected $configModel;
    protected $placePropModel;
    protected $visitorModel;
    protected $actionModel;
    protected $ledgerRoomModel;
    protected $checkinOther;

    public function __construct()
    {

        $this->redis = alone_redis();
        $this->redis->select(0);

        $this->checkinModel = new CheckinRecord();
        $this->placeModel = new Place();
        $this->configModel = new Config();
        $this->placePropModel = new PlaceProp();
        $this->visitorModel = new Visitor();
        $this->actionModel = new Action();
        $this->ledgerRoomModel = new LedgerRoom();
        $this->checkinOther = new CheckinOther();

    }

    public function totalCheck(string $orgId)
    {
        $outData = [];
        $start = date('Y-m-d');
        $end = date('Y-m-d 23:59:59');
        //待入住、待退宿、待换房
        $waitObj = $this->checkinModel
            ->where('ORG_ID', $orgId)
            ->whereIn('STATE',['WAIT_CHECKIN','WAIT_CHECKOUT','WAIT_CHANGE'])
            ->group('STATE')
            ->column('COUNT(*) cnt','STATE');
        //入住、换房
        $subQuery = $this->checkinModel
            ->field("IF(CHECK_ID='','checkin','change') cnt_check")
            ->where('ORG_ID', $orgId)
            ->where('STATE','CHECKIN')
            ->whereBetween('CHECKIN_DATE', [$start, $end])
            ->buildSql();
        $subObj = Db::table($subQuery, 't')
            ->alias('a')
            ->group('a.cnt_check')
            ->column("COUNT(*) cnt", "cnt_check");

        $outData['WAIT_IN'] = Arr::get($waitObj,'WAIT_CHECKIN',0);
        $outData['WAIT_OUT'] = Arr::get($waitObj,'WAIT_CHECKOUT',0);
        $outData['WAIT_CHANGE'] = Arr::get($waitObj,'WAIT_CHANGE',0);
        $outData['CNT_IN'] = Arr::get($subObj,'checkin',0);
        $outData['CNT_CHANGE'] = Arr::get($subObj,'change',0);
        //退宿
        $outData['CNT_OUT'] = $this->checkinModel
            ->where('ORG_ID', $orgId)
            ->where('STATE','CHECKOUT')
            ->whereBetween('CHECKOUT_DATE', [$start, $end])
            ->count();

        return $outData;
    }

    /**
     * 统计房间信息
     * @param string $orgId
     * @return mixed
     * DateTime: 2025/4/19 15:20
     */
    public function totalRoom(string $orgId)
    {
        $sqlRoom = "SELECT 
            SUM(CASE WHEN STATUS IS NOT NULL then 1 else 0 end) 总房数,
            SUM(CASE WHEN STATUS = 'VACANT' then 1 else 0 end) 未住满,
            SUM(CASE WHEN STATUS = 'EMPTY' then 1 else 0 end) 空房数,
            SUM(CASE WHEN STATUS = 'EMPTY' AND LINK_TYPE=4 then 1 else 0 end) 空招待房数
            FROM dor_place p
            WHERE p.TYPE='ROOM' AND p.ORG_ID='{$orgId}' AND DELETE_TIME IS NULL";

        $sqlBed = "SELECT
            SUM(CASE WHEN BP_TYPE <> 'MISC' then 1 else 0 end) 总床位数,
            SUM(CASE WHEN BP_STATUS = 'USED' AND BP_TYPE <> 'MISC' then 1 else 0 end) 入住人数,
            SUM(CASE WHEN BP_STATUS = 'UNUSED' AND BP_TYPE <> 'MISC' then 1 else 0 end) 空床位数
            FROM (
            SELECT a.*,b.* FROM (
            SELECT p.ID,p.NO
            FROM dor_place p
            LEFT JOIN dor_place_prop pp ON p.NO = pp.FIELD_NAME
            WHERE pp.FIELD_VALUE IS NOT NULL
            AND p.TYPE='ROOM' AND p.ORG_ID='{$orgId}' AND DELETE_TIME IS NULL) a
            LEFT JOIN (
            SELECT pr.A_ID,bp.NO BP_NO,pr.B_ID,bp.STATUS BP_STATUS,bp.LINK_TYPE BP_TYPE FROM dor_place_relation pr
            LEFT JOIN dor_place bp ON pr.B_ID=bp.ID
            WHERE pr.A_ID IS NOT NULL
            AND bp.TYPE='BED' AND bp.ORG_ID='{$orgId}') b ON a.ID = b.A_ID
            WHERE b.A_ID IS NOT NULL) c ";

        $sqlBuild = "SELECT COUNT(*) 总栋数 FROM (
            SELECT DISTINCT HOUSE_TYPE FROM dor_place p 
            WHERE p.TYPE='ROOM' AND p.ORG_ID='{$orgId}' AND DELETE_TIME IS NULL) a;";

        $roomObj = Db::query($sqlRoom);
        $bedObj = Db::query($sqlBed);
        $buildObj = Db::query($sqlBuild);

        return array_merge($roomObj[0], $bedObj[0], $buildObj[0]);
    }

    public function lists(string $orgId, array $param)
    {
        $object = $this->checkinModel;

        if (!empty($orgId)) {
            $object->where("ORG_ID", $orgId);
        }
        if (!empty($param['STATE'])) {
            $object->where("STATE", $param['STATE']);
        }
        if (!empty($param['CHECKIN_START'])) {
            $object->where("CHECKIN_DATE", '>=', $param['CHECKIN_START']);
        }
        if (!empty($param['CHECKIN_END'])) {
            $object->where("CHECKIN_DATE", '<=', $param['CHECKIN_END']);
        }
        if (!empty($param['CHECKOUT_START'])) {
            $object->where("CHECKOUT_DATE", '>=', $param['CHECKOUT_START']);
        }
        if (!empty($param['CHECKOUT_END'])) {
            $object->where("CHECKOUT_DATE", '<=', $param['CHECKOUT_END']);
        }
        if (!empty($param['PERSON_ID'])) {
            $object->where("PERSON_ID", 'like', '%'.$param['PERSON_ID'].'%');
        }
        if (!empty($param['IDCARD'])) {
            $empNo = (new EmpBaseInfo())->where('id_card', 'like', '%'.$param['IDCARD'].'%')->value('emp_num');
//            $visitIds =  $this->visitorModel
//                ->where('ID_CARD', 'like', '%'.$param['IDCARD'].'%')
//                ->value('ID');
            if (!empty($empNo)) {
                $object->where("PERSON_ID", $empNo);
            }
        }
        if (!empty($param['USERNAME'])) {
            $empNo = (new EmpBaseInfo())->where('name', 'like', '%'.$param['USERNAME'].'%')->value('emp_num');
            if (!empty($empNo)) {
                $object->where("PERSON_ID", $empNo);
            }
        }
        if (!empty($param['ROOM_NAME'])) {
            $roomIds = $this->placeModel
                ->where('TYPE', 'ROOM')
                ->where('NAME', 'like', '%'.$param['ROOM_NAME'].'%')
                ->column('ID');
            $object->whereIn("ROOM_ID", array_values($roomIds));
        }

        $list = $object
            ->order('CREATE_TIME', 'desc')
            ->paginate(['list_rows' => $param['page_size'], 'page' => $param['page']])
            ->toArray();
        $roomType = $this->configModel->getConf($orgId, "ROOM_TYPE");
        $roomIds = array_column($list['data'], 'ROOM_ID');
        $roomList = $this->placeModel
            ->alias('p')
            ->join('dor_place_prop pp', 'pp.FIELD_NAME=p.NO', 'left')
            ->whereIn('p.ID', $roomIds)
            ->column('p.ID,p.NAME,p.LINK_TYPE,pp.FIELD_VALUE', 'p.ID');
        $bedIds = array_column($list['data'], 'BED_ID');
        $bedList = $this->placeModel
            ->alias('p')
            ->whereIn('p.ID', $bedIds)
            ->column('p.NAME', 'p.ID');

        foreach ($list['data'] as &$v) {
            if (is_numeric($v['PERSON_ID'])) {
                $emp = $this->getVisitor($v['PERSON_ID']);
                $v['PERSON_ID'] = '';
            } else {
                $emp = $this->getEmpCache($v['PERSON_ID']);
            }

            $v['NAME'] = $emp['name'] ?? '';
            $v['TEL'] = $emp['phone'] ?? '';
            $v['IDCARD'] = $emp['idCard'] ?? '';
            $v['DEPT_NAME'] = $emp['deptName'] ?? '';
            $v['LEVEL'] = $emp['sequenceName'] ?? '';
            $v['SEX'] = get_gender($emp['idCard']);

            $roomInfo = $roomList[$v['ROOM_ID']] ?? [];
            $v['ROOM_NAME'] = $roomInfo['NAME'] ?? '';
            $v['BED_NAME'] = $bedList[$v['BED_ID']] ?? '';

            $v['ROOM_TYPE'] = '';
            if (isset($roomInfo['LINK_TYPE'])) {
                $v['ROOM_TYPE'] = $roomType[$roomInfo['LINK_TYPE']] ?? '';
            }

//            $v['ROOM_PROP'] = !empty($roomInfo['FIELD_VALUE']) ? json_decode($roomInfo['FIELD_VALUE'], true) : [];
//            $v['UNUSED_KEYS'] = 0;

//            if (!empty($v['ROOM_PROP']['KEYS_NUM'])) {
//                $usedKey = $keyList[$v['ROOM_ID']] ?? 0;
//                $v['UNUSED_KEYS'] = $v['ROOM_PROP']['KEYS_NUM'] - $usedKey;
//            }
        }

        return $list;
    }

    public function info(string $orgId, int $checkId)
    {
        $info = $this->checkinModel
            ->field('CREATE_TIME,UPDATE_TIME,CREATE_USER,UPDATE_USER', true)
            ->find($checkId);
        if (empty($info)) {
            return [];
        }

        $roomType = $this->configModel->getConf($orgId, "ROOM_TYPE");
        $room = $this->placeModel
            ->alias('p')
            ->where('p.ID', $info['ROOM_ID'])
            ->field('p.ID,p.NAME,p.LINK_TYPE')
            ->find();
        $bedName = $this->placeModel
            ->alias('p')
            ->where('p.ID', $info['BED_ID'])
            ->value('p.NAME');

        if (is_numeric($info['PERSON_ID'])) {
            $emp = $this->getVisitor($info['PERSON_ID']);
            $info['PERSON_ID'] = '';
        } else {
            $emp = $this->getEmpCache($info['PERSON_ID']);
        }

        $info['NAME'] = $emp['name'] ?? '';
        $info['TEL'] = $emp['phone'] ?? '';
        $info['IDCARD'] = $emp['idCard'] ?? '';
        $info['DEPT_NAME'] = $emp['deptName'] ?? '';
        $info['LEVEL'] = $emp['sequenceName'] ?? '';
        $info['SEX'] = get_gender($emp['idCard']);

        $info['ROOM_NAME'] = $room['NAME'] ?? '';
        $info['BED_NAME'] = $bedName ?? '';
        $info['LINK_TYPE'] = $room['LINK_TYPE'] ?? '';
        $info['ROOM_TYPE'] = $roomType[$room['LINK_TYPE']] ?? '';
        //其他信息
        $info['OTHER'] = $this->checkinOther
            ->where('CHECKIN_ID', $checkId)
            ->column('FIELD_VALUE','FIELD_NAME');

        return $info;
    }

    public function infoByNo(string $empNo)
    {
        $info = $this->checkinModel
            ->alias('cr')
            ->join('dor_place p','p.ID=cr.ROOM_ID')
            ->field('cr.ID,cr.PERSON_ID EMP_NO,cr.CHECKIN_DATE,cr.CHECKOUT_DATE,cr.STATE,cr.ASSIGN_KEYS,p.NO,p.NAME')
            ->whereIn('cr.STATE',['CHECKIN','WAIT_CHECKOUT'])
            ->where('cr.PERSON_ID',$empNo)
            ->find();
        if (empty($info)) {
            return [];
        }

        return $info->toArray();
    }

    public function roomCheckin(int $roomId)
    {
        $bed = $this->placeModel
            ->field('a.ID,NO,NAME,SEQ,ORG_ID,LINK_TYPE,HOUSE_TYPE,STATUS')
            ->alias('a')
            ->join('dor_place_relation b', "a.ID=b.B_ID")
            ->where('a.TYPE', 'BED')
            ->where('b.A_ID', $roomId)
            ->where('a.LINK_TYPE', '<>','MISC')
            ->select();
        $bed = collection($bed)->toArray();

        $bedIds = array_column($bed, 'ID');
        $checkin = $this->checkinModel
            ->whereIn('BED_ID', $bedIds)
            ->where('STATE', '<>', 'CHECKOUT')
            ->column('ID CHECKIN_ID,BED_ID,PERSON_ID,PERSON_TYPE,CHECKIN_DATE,ASSIGN_KEYS,STATE,REMARK', 'BED_ID');

        $data = [];
        foreach ($bed as $v) {
            $check = $checkin[$v['ID']] ?? null;
            if ($check) {
                if (is_numeric($check['PERSON_ID'])) {
                    $emp = $emp = $this->getVisitor($check['PERSON_ID']);
                    $v['PERSON_ID'] = '';
                } else {
                    $emp = $this->getEmpCache($check['PERSON_ID']);
                }

                $check['NAME'] = $emp['name'] ?? '';
                $check['TEL'] = $emp['phone'] ?? '';
                $check['IDCARD'] = $emp['idCard'] ?? '';
                $v['DEPT_NAME'] = $emp['deptName'] ?? '';
            } else {
                $check = [
                    'CHECKIN_ID' => '',
                    'BED_ID' => '',
                    'PERSON_ID' => '',
                    'CHECKIN_DATE' => '',
                    'ASSIGN_KEYS' => '',
                    'STATE' => '',
                    'REMARK' => '',
                    'NAME' => '',
                    'TEL' => '',
                    'IDCARD' => '',
                ];
            }
            $data[] = array_merge($v, $check);

        }

        return $data;
    }

    public function addCheckin(array $param)
    {
        $room = $this->placeModel->find($param['ROOM_ID']);
        if (!$room) {
            app_exception('房间信息不存在');
        }
        if (!in_array($room['STATUS'], ['EMPTY','VACANT'])) {
            app_exception('房间状态异常，不可入住');
        }

        $bed = $this->placeModel->find($param['BED_ID']);
        if (!$bed) {
            app_exception('床位信息不存在');
        }
        if ($bed['STATUS'] != 'UNUSED') {
            app_exception('床位状态不可用');
        }

        //房间钥匙总数
        $allKey = $this->checkinModel
            ->where('ROOM_ID', $param['ROOM_ID'])
            ->whereIn('STATE', ['WAIT_CHECKIN','CHECKIN','WAIT_CHECKOUT'])
            ->column('ASSIGN_KEYS');
        $prop = $this->placePropModel->getConf($room['NO']);
        if (!empty($prop['KEYS_NUM'])) {
            $allNum = array_sum(array_values($allKey));
            if ($prop['KEYS_NUM'] < ($allNum + $param['ASSIGN_KEYS'])) {
                app_exception('超出最大钥匙数量');
            }
        }

        Db::startTrans();
        try {
            $waitObj = null;
            if ($param['PERSON_TYPE'] == 'TEMP_PERSON') {
                //访客
                $isCheck = $this->checkinModel
                    ->alias('c')
                    ->join('dor_visitor v', 'v.ID=c.PERSON_ID')
                    ->where('v.ID_CARD', $param['ID_CARD'])
                    ->whereIn('STATE', ['WAIT_CHECKIN', 'CHECKIN', 'WAIT_CHECKOUT'])
                    ->field('c.ID,c.STATE')
                    ->find();
                if (!empty($isCheck)) {
                    if (in_array($isCheck['STATE'],['CHECKIN', 'WAIT_CHECKOUT']))
                        app_exception('员工已登记入住，请勿重复操作');
                    $waitObj = $isCheck;
                } else {
                    //写入访客信息
                    $visitData = [
                        'USERNAME' => $param['USERNAME'],
                        'ID_CARD' => $param['ID_CARD'],
                        'TEL' => $param['TEL'],
                        'SEX' => $param['SEX'],
                        'ADDRESS' => $param['ADDRESS'],
                        'SOURCE' => $param['SOURCE'],
                        'CREATE_TIME' => date('Y-m-d H:i:s'),
                    ];
                    //是否存在旧记录
                    $visitInfo = $this->visitorModel
                        ->where('ID_CARD', $param['ID_CARD'])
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

                    //关联ID
                    $param['PERSON_ID'] = $visitId;
                }

            } else {
                //员工
                $isCheck = $this->checkinModel
                    ->where('PERSON_ID', $param['PERSON_ID'])
                    ->whereIn('STATE', ['WAIT_CHECKIN', 'CHECKIN', 'WAIT_CHECKOUT'])
                    ->field('ID,STATE')
                    ->find();
                if (!empty($isCheck)) {
                    if (in_array($isCheck['STATE'],['CHECKIN', 'WAIT_CHECKOUT']))
                        app_exception('员工已登记入住，请勿重复操作');
                    $waitObj = $isCheck;
                }
            }

            if (!is_null($waitObj)) {
                //待入住
                $data = [
                    'ROOM_ID' => $param['ROOM_ID'],
                    'BED_ID' => $param['BED_ID'],
                    'ASSIGN_KEYS' => $param['ASSIGN_KEYS'],
                    'STATE' => 'CHECKIN',
                    'CHECKIN_REASON' => 'APPLY',
                    'CHECKIN_DATE' => date('Y-m-d 00:00:00', strtotime($param['CHECKIN_DATE'])),
                ];
                //更新
                $rs0 = $waitObj->save($data);
                if (!$rs0) {
                    throw new Exception('入住操作失败');
                }
                //发送微信通知
                //{\"thing1\":\"朱\",\"character_string2\":\"1-101\",\"thing3\":\"李文卓\",\"phone_number4\":\"18673104270\",\"url\":\"https://www.baidu.com\"}
                $emp = $this->getEmpCache($param['PERSON_ID']);

                if ($emp) {
                    $sendPar = [
                        'thing1' => $emp['name'],
                        'character_string2' => $room['NAME'],
                        'thing3' => '',
                        'phone_number4' => $emp['phone']
                    ];
                    $rs1 = Kww::sendMsg($sendPar);
                }

            } else {
                Arr::forget($param, ['USERNAME', 'ID_CARD', 'TEL', 'SEX', 'ADDRESS', 'SOURCE']);
                $param['ORG_ID'] = $room['ORG_ID'];
                $param['STATE'] = 'CHECKIN';
                empty($param['CHECKIN_DATE']) && $param['CHECKIN_DATE'] = date('Y-m-d H:i:s');

                $rs0 = $this->checkinModel->save($param);
                if (!$rs0) {
                    throw new Exception('入住操作失败');
                }
            }

            //更新床位
            $this->setRoomStatus($param['ROOM_ID'], $param['BED_ID'], 'checkin');
            Db::commit();
            return $rs0;
        } catch (Exception $e) {
            Db::rollback();
            app_exception($e->getMessage());
        }

    }

    public function editCheckin(array $param)
    {
        $room = $this->placeModel->find($param['ROOM_ID']);
        if (!$room) {
            app_exception('房间信息不存在');
        }
        $bed = $this->placeModel->find($param['BED_ID']);
        if (!$bed) {
            app_exception('床位信息不存在');
        }

        $checkin = $this->checkinModel->find($param['ID']);
        if (empty($checkin)) {
            app_exception('系统数据异常');
        }
        Arr::forget($param, ['ID', 'PERSON_ID','ID_CARD']);

        //房间钥匙总数
        $allKey = $this->checkinModel
            ->where('ROOM_ID', $param['ROOM_ID'])
            ->where('ID', "<>", $checkin['ID'])
            ->whereIn('STATE', ['WAIT_CHECKIN','CHECKIN','WAIT_CHECKOUT'])
            ->column('ASSIGN_KEYS');
        $prop = $this->placePropModel->getConf($room['NO']);
        if (!empty($prop['KEYS_NUM'])) {
            $allNum = array_sum(array_values($allKey));
            if ($prop['KEYS_NUM'] < ($allNum + $param['ASSIGN_KEYS'])) {
                app_exception('超出最大钥匙数量');
            }
        }
        $param['STATE'] = 'CHECKIN';
        $param['CHECKIN_DATE'] = date('Y-m-d 00:00:00', strtotime($param['CHECKIN_DATE']));
        $rs0 = $checkin->save($param);
        if (!$rs0) {
            throw new Exception('入住操作失败');
        }

        if ($param['STATE'] == 'CHECKIN') {
            $this->setRoomStatus($param['ROOM_ID'], $param['BED_ID'], 'checkin');
        }

        return $rs0;
    }

    public function setKeys(array $param)
    {
        $checkin = $this->checkinModel->find($param['ID']);
        if (empty($checkin)) {
            app_exception('系统数据异常');
        }
        unset($param['ID']);
        $room = $this->placeModel->find($checkin['ROOM_ID']);
        if (!$room) {
            app_exception('房间信息不存在');
        }
        //房间钥匙总数
        $prop = $this->placePropModel->getConf($room['NO']);

        $data = [];
        if (isset($param['ASSIGN_KEYS'])) {
            if ($param['ASSIGN_KEYS'] < 0) app_exception('钥匙数不能为负');
            $allKey = $this->checkinModel
                ->where('ROOM_ID', $checkin['ROOM_ID'])
                ->where('ID', "<>", $checkin['ID'])
                ->whereIn('STATE', ['WAIT_CHECKIN','CHECKIN','WAIT_CHECKOUT'])
                ->column('ASSIGN_KEYS');
            if (!empty($prop['KEYS_NUM'])) {
                $allNum = array_sum(array_values($allKey));
                if ($prop['KEYS_NUM'] < ($allNum + $param['ASSIGN_KEYS'])) {
                    app_exception('超出最大钥匙数量');
                }
            }
            $data['ASSIGN_KEYS'] = $param['ASSIGN_KEYS'];
        }
        if (isset($param['RETURN_KEYS'])) {
            if ($param['RETURN_KEYS'] < 0) app_exception('钥匙数不能为负');

            if (!empty($prop['KEYS_NUM'])) {
                if ($prop['KEYS_NUM'] < $param['RETURN_KEYS']) {
                    app_exception('超出最大归还钥匙数量');
                }
            }
            $data['RETURN_KEYS'] = $param['RETURN_KEYS'];
        }


        if (empty($data)) {
            app_exception('暂无数据更新');
        }

        return $checkin->save($data);   
    }

    public function preCheckout(string $orgId, array $param)
    {
        $endTimeStr = $param['CHECKOUT_DATE'] ?? date('Y-m-d 23:59:59');
        $checkin = $this->checkinModel
            ->whereIn('STATE', ['CHECKIN', 'WAIT_CHECKOUT'])
            ->find($param['ID']);
        if (empty($checkin)) {
            app_exception('当前未入住');
        }
        //房间属性
        $room = $this->placeModel
            ->where('ID', $checkin['ROOM_ID'])
            ->find();
        if (in_array($room['LINK_TYPE'], Sys::RoomFeeLog) && empty($param['ELECTRIC'])) {
            app_exception('用电度数不能为空');
        }
        //宿舍上个结算日
        $electric = $param['ELECTRIC'] ?? 0;
        $eleRange = $this->getRoomPre($checkin['ROOM_ID'], $electric);
        if ($eleRange < 0) {
            app_exception('房间电费低于记录值');
        }
        $feeArr = ElectricService::instance()->calPerson($orgId, $checkin['ID'], $eleRange, $endTimeStr);

        if (empty($feeArr)) {
            app_exception('电费数据异常');
        }
        //返回当前退宿数据
        $feeData = array_filter($feeArr, function ($it2) use ($param) {
            return $it2['check_id'] == $param['ID'];
        });
        $feeData = reset($feeData);
        //周期内员工已产生电费展示
        $feeLog = $this->actionModel
            ->alias('a')
            ->join('dor_fee_period fp', 'fp.ID=a.FEE_PERIOD_ID')
            ->join('dor_fee_ledger fl', 'fl.ACTION_ID=a.ID')
            ->where('a.NAME', $checkin['PERSON_ID'])
            ->whereIn('fl.BUSI_TYPE', ['ELECTRIC_FEE','ELECTRIC_SUBSIDY'])
            ->where('fp.BEGIN_TIME', '>=', date('Y-m-01'))
            ->field('a.ID,fp.BEGIN_TIME,fp.END_TIME,fl.BUSI_TYPE,fl.RECORD_DATA')
            ->select();

        $fee = [];
        foreach ($feeLog as $it) {
            $fee[$it['ID']]['BEGIN_TIME'] = $it['BEGIN_TIME'];
            $fee[$it['ID']]['END_TIME'] = $it['END_TIME'];
            $fee[$it['ID']]['FEE'] = $it['BUSI_TYPE'] == 'ELECTRIC_FEE' ? $it['RECORD_DATA'] : 0;
            $fee[$it['ID']]['SUBSIDY'] = $it['BUSI_TYPE'] == 'ELECTRIC_SUBSIDY' ? $it['RECORD_DATA'] : 0;
        }
        $feeEnd[] = [
            'BEGIN_TIME' => $feeData['begin_time'],
            'END_TIME' => $feeData['end_time'],
            'FEE' => $feeData['pay'],
            'SUBSIDY' => $feeData['sub'],
        ];
        $FEE = array_merge($fee, $feeEnd);
        $ASSIGN_KEYS = $checkin['ASSIGN_KEYS'];

        //确认退宿缓存
        $this->redis->set(sprintf(BaseCache::fee_emp, $checkin['PERSON_ID']), json_encode($feeArr), 180);
        $this->redis->set(sprintf(BaseCache::fee_num, $checkin['PERSON_ID']), $electric, 180);

        return compact('FEE','ASSIGN_KEYS');
    }

    /**
     * 处理房间床位状态
     * @param $roomId
     * @param $bedId
     * @param string $flag
     * @return bool
     * DateTime: 2024-03-14 9:44
     */
    public function setRoomStatus($roomId, $bedId, $flag='checkin')
    {
        $bed = $this->placeModel
            ->alias('a')
            ->join('dor_place_relation b', "a.ID=b.B_ID")
            ->where('a.TYPE', 'BED')
            ->where('b.A_ID', $roomId)
            ->where('a.LINK_TYPE','<>', 'MISC')
            ->column('LINK_TYPE,STATUS', 'a.ID');
        $bedLink = $this->placeModel->where('ID',$bedId)->value('LINK_TYPE');
        //多人床位处理
        $checkCnt = $this->checkinModel
            ->where('BED_ID', $bedId)
            ->whereIn('STATE', ['WAIT_CHECKIN','CHECKIN','WAIT_CHECKOUT'])
            ->count('ID');
        if ($bedLink == 'MULTI' && $checkCnt < 1) {
            return true;
        }

        if ($flag == 'checkout') {
            $used = array_filter($bed, function ($item){
                return $item['STATUS'] == 'USED';
            });
            $roomStatus = count($used) <= 1 ? 'EMPTY' : 'VACANT';
            $bedStatus = 'UNUSED';
        } else {
            $unused = array_filter($bed, function ($item){
                return $item['STATUS'] == 'UNUSED';
            });
            $roomStatus = count($unused) <= 1 ? 'FULL' : 'VACANT';
            $bedStatus = 'USED';
        }

        Db::startTrans();
        try {
            $rsRoom = $this->placeModel->find($roomId)->save(['STATUS'=>$roomStatus]);
            $rsBed = $this->placeModel->find($bedId)->save(['STATUS'=>$bedStatus]);
            if ($rsRoom === false || $rsBed === false) {
                throw new Exception('房间床位同步失败');
            }

            Db::commit();
            return true;
        } catch (Exception $e) {
            Db::rollback();
            app_exception($e->getMessage());
        }

        return false;
    }

    public function upRoomStatus($roomId)
    {
        $bed = $this->placeModel
            ->alias('a')
            ->join('dor_place_relation b', "a.ID=b.B_ID")
            ->where('a.TYPE', 'BED')
            ->where('b.A_ID', $roomId)
            ->where('a.LINK_TYPE', '<>', 'MISC')
            ->column('LINK_TYPE,STATUS', 'a.ID');
        $unused = array_filter($bed, function ($item){
            return $item['STATUS'] == 'UNUSED';
        });
        $roomStatus = count($unused) < 1 ? 'FULL' : 'VACANT';
        $rsRoom = $this->placeModel->find($roomId)->save(['STATUS'=>$roomStatus]);
        if ($rsRoom === false) {
            throw new Exception('房间状态更新失败');
        }

        return true;
    }

    public function getEmpCache($personId)
    {
        $empStr = $this->redis->get(sprintf(BaseCache::base_emp, $personId));
        return !empty($empStr) ? json_decode($empStr, true) : [];
    }

    public function getVisitor($personId)
    {
        $empStr = $this->visitorModel
            ->field('USERNAME name,TEL phone,ID_CARD idCard')
            ->where('ID', $personId)
            ->find();;
        return !empty($empStr) ? $empStr->toArray() : [];
    }

    public function export(string $orgId, array $param)
    {
        $object = $this->checkinModel
            ->field('ROOM_ID,PERSON_ID,PERSON_TYPE,CHECKIN_DATE,CHECKOUT_DATE,ASSIGN_KEYS,RETURN_KEYS,STATE');

        if (!empty($orgId)) {
            $object->where("ORG_ID", $orgId);
        }
        if (!empty($param['STATE'])) {
            $object->where("STATE", $param['STATE']);
        }
        if (!empty($param['CHECKIN_START'])) {
            $object->where("CHECKIN_DATE", '>=', $param['CHECKIN_START']);
        }
        if (!empty($param['CHECKIN_END'])) {
            $object->where("CHECKIN_DATE", '<=', $param['CHECKIN_END']);
        }
        if (!empty($param['PERSON_ID'])) {
            $object->where("PERSON_ID", $param['PERSON_ID']);
        }

        $list = $object
            ->order('CHECKIN_DATE', 'desc')
            ->select();
        $list = collection($list)->toArray();

        $roomIds = array_column($list, 'ROOM_ID');
        $roomList = $this->placeModel->whereIn('ID', $roomIds)->column('ID,NAME,LINK_TYPE', 'ID');
        $roomType = $this->configModel->getConf($orgId, "ROOM_TYPE");
        $stateMap = $this->checkinModel->stateMap;

        $data = [];
        foreach ($list as $k=>$v) {
            if (is_numeric($v['PERSON_ID'])) {
                $emp = $this->getVisitor($v['PERSON_ID']);
                $v['PERSON_ID'] = '';
            } else {
                $emp = $this->getEmpCache($v['PERSON_ID']);
            }
            $roomInfo = $roomList[$v['ROOM_ID']] ?? [];

            $data[] = [
                'NAME' => $emp['name'] ?? '',
                'PERSON_ID' => $v['PERSON_ID'],
                'STATE' => $stateMap[$v['STATE']] ?? '',
                'IDCARD' => $emp['idCard'] ?? '',
                'TEL' => $emp['phone'] ?? '',
                'DEPT_NAME' => $emp['deptName'] ?? '',
                'ROOM_NAME' => $roomInfo['NAME'] ?? '',
                'ROOM_TYPE' => !empty($roomInfo['LINK_TYPE']) ? $roomType[$roomInfo['LINK_TYPE']] : '',
                'CHECKIN_DATE' => $v['CHECKIN_DATE'],
                'CHECKOUT_DATE' => $v['CHECKOUT_DATE'],
                'ASSIGN_KEYS' => $v['ASSIGN_KEYS'],
                'RETURN_KEYS' => $v['RETURN_KEYS'],
            ];

        }
        //上传excel
        $header = ['姓名','工号','入住状态','身份证','联系电话','部门','房间名','房间类型','入住时间','退宿时间','分配钥匙数','归还钥匙数'];
        return CommonService::instance()->putExcel($header, $data, date('Y-m-d').'入住记录');
    }

    /**
     * 待入住队列处理
     * @param string $body
     * @return int
     * DateTime: 2024-03-28 17:25
     */
    public function queueWaitCheckin(string $body)
    {
        $data = json_decode($body, true);
        if (empty($data)) {
            return 0;
        }
        $empInfo = $this->getEmpCache($data['emp_id']);
        if (empty($empInfo)) {
            return 0;
        }
        $exist = $this->checkinModel
            ->where('PERSON_ID', $data['emp_id'])
            ->whereIn('STATE', ['WAIT_CHECKIN','CHECKIN','WAIT_CHECKOUT'])
            ->value('ID');
        if ($exist) {
            return 0;
        }

        $rs0 = $this->checkinModel
            ->save([
                'PERSON_ID' => $data['emp_id'],
                'PERSON_TYPE' => 'BASE_PERSON',
                'CHECKIN_REASON' => '基地员工入住',
                'STATE' => 'WAIT_CHECKIN',
            ]);
        if (!$rs0) {
            return 1;
        }
        return 0;
    }

    public function visitInfo(string $idCard)
    {
        $info = $this->visitorModel
            ->where('ID_CARD', $idCard)
            ->field('CREATE_TIME,UPDATE_TIME', true)
            ->find();
        if (empty($info)) {
            return [];
        }

        return $info;
    }

    /**
     * @param string $orgId
     * @param array $param
     * @return string[]
     * DateTime: 2024-06-03 10:36
     */
    public function changeOut(string $orgId,array $param)
    {
        $endTimeStr = $param['ENDTIME'] ?? date('Y-m-d 23:59:59');
        $checkin = $this->checkinModel->find($param['CHECK_ID']);
        if (empty($checkin)) {
            app_exception('系统数据异常');
        }
        if (!in_array($checkin['STATE'], ['CHECKIN','WAIT_CHANGE','WAIT_CHECKOUT'])) {
            app_exception('入住状态异常，无法换宿');
        }
        //原房间属性
        $roomLink = $this->placeModel
            ->where('ID', $checkin['ROOM_ID'])
            ->value('LINK_TYPE');
        if (in_array($roomLink, Sys::RoomFeeLog) && empty($param['ELECTRIC'])) {
            app_exception('用电度数不能为空');
        }
        $roomOld = $this->placeModel->find($checkin['ROOM_ID']);
        $room = $this->placeModel->find($param['ROOM_ID']);
        if (!$room) {
            app_exception('房间信息不存在');
        }
        if (!in_array($room['STATUS'], ['EMPTY','VACANT'])) {
            app_exception('房间状态异常，不可入住');
        }

        $bed = $this->placeModel->find($param['BED_ID']);
        if (!$bed) {
            app_exception('床位信息不存在');
        }
        if ($bed['STATUS'] != 'UNUSED') {
            app_exception('床位状态不可用');
        }

        //房间钥匙总数
        $allKey = $this->checkinModel
            ->where('ROOM_ID', $param['ROOM_ID'])
            ->whereIn('STATE', ['WAIT_CHECKIN','CHECKIN','WAIT_CHECKOUT'])
            ->column('ASSIGN_KEYS');
        $prop = $this->placePropModel->getConf($room['NO']);
        if (!empty($prop['KEYS_NUM'])) {
            $allNum = array_sum(array_values($allKey));
            if ($prop['KEYS_NUM'] < ($allNum + $checkin['ASSIGN_KEYS'])) {
                app_exception('超出最大钥匙数量');
            }
        }

        Db::startTrans();
        try {
            //退宿电费计算
            $electric = $param['ELECTRIC'] ?? 0;
            $eleRange = $this->getRoomPre($checkin['ROOM_ID'], $electric);
            if ($eleRange < 0) {
                app_exception('房间电费低于记录值');
            }
            $feeArr = ElectricService::instance()->calPerson($orgId, $checkin['ID'], $eleRange, $endTimeStr);

            //房间电费记录新增
            ElectricService::instance()->eleHandle($roomOld->toArray(), $electric, $endTimeStr);
            $rs0 = ElectricService::instance()->feeHandle($feeArr);
            if ($rs0['msg'] != 'success') {
                app_exception('操作失败，请咨询管理员');
            }

            $dt = date('Y-m-d H:i:s');
            //新增入住
            $checkinNew = [
                'ROOM_ID' => $param['ROOM_ID'],
                'BED_ID' => $param['BED_ID'],
                'PERSON_ID' => $checkin['PERSON_ID'],
                'PERSON_TYPE' => $checkin['PERSON_TYPE'],
                'CHECKIN_DATE' => date('Y-m-d', strtotime("+1 day",strtotime($endTimeStr))),
                'ASSIGN_KEYS' => $checkin['ASSIGN_KEYS'],
                'RETURN_KEYS' => $checkin['RETURN_KEYS'],
                'ORG_ID' => $checkin['ORG_ID'],
                'STATE' => 'CHECKIN',
                'CHECK_ID' => str_join($checkin['ID'])
            ];
            $rs1 = $this->checkinModel->save($checkinNew);
            if (!$rs1) {
                throw new Exception('入住操作失败');
            }
            //退宿
            $checkout = [
                'STATE' =>  'CHECKOUT',
                'CHECKOUT_DATE' =>  $endTimeStr,
                'CHECKOUT_REASON' =>  '换宿',
            ];
            $rs2 = $checkin->save($checkout);
            if ($rs2 === false) {
                throw new Exception('换宿操作失败');
            }

            //更新床位状态
            $this->setRoomStatus($checkin['ROOM_ID'], $checkin['BED_ID'], 'checkout');
            $this->setRoomStatus($param['ROOM_ID'], $param['BED_ID'], 'checkin');

            Db::commit();
            return ['msg'=>'success'];
        } catch (Exception $e) {
            Db::rollback();
            app_exception($e->getMessage());
        }

    }

    /**
     * 获取宿舍上个结算日
     * @param $roomId
     * @param $electric
     * @return int|mixed|string
     * DateTime: 2024-07-25 9:27
     */
    public function getRoomPre($roomId, $electric, $calAuto=false)
    {
        //宿舍上个结算日
        $roomPre = $this->ledgerRoomModel
            ->where('E_ID', $roomId)
            ->where('STATUS','=', 'CAL_YES')
            ->field('MAX(RECORD_DATA) RECORD_DATA')
            ->find();

        //周期电量差
        if (!empty($roomPre['RECORD_DATA']) && $electric > 0) {
            $eleRange = bcsub($electric, bcdiv($roomPre['RECORD_DATA'], 100, 2), 2);
        } else {
            $eleRange = $electric;
        }

        return $eleRange;
    }

    public function modifyCheckin($checkIds, $param)
    {

        $stateArr = $this->checkinModel->whereIn('ID', $checkIds)->column('STATE', 'ID');
        $filterState = array_filter($stateArr, function ($state) {
            return in_array($state, ['WAIT_CHANGE']);
        });
        $checkinIds = array_keys($filterState);
        $data = array_map(function ($checkId) use ($param, $checkinIds) {
            if (in_array($checkId, $checkinIds)) {
                return array_merge(['ID'=>$checkId], ['STATE'=>'CHECKIN']);
            } else {
                return array_merge(['ID'=>$checkId], $param);
            }
        }, $checkIds);
        $rs = $this->checkinModel->saveAll($data);
        if ($rs === false) {
            app_exception('操作失败');
        }
        return ['msg'=>'success'];
    }

}