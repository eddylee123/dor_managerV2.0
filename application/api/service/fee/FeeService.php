<?php
namespace app\api\service\fee;

use app\api\library\Kww;
use app\api\model\fee\Action;
use app\api\model\fee\FeeLedger;
use app\api\model\fee\FeePeriod;
use app\api\model\place\Place;
use app\api\model\record\CheckinRecord;
use app\api\model\view\LedgerCheckin;
use app\api\model\view\LedgerRoom;
use app\api\service\api\CommonService;
use app\api\service\BaseService;
use app\api\service\user\CheckinService;
use app\cache\BaseCache;
use app\constant\Sys;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use think\Db;
use think\Exception;

class FeeService extends BaseService
{

    protected $redis;
    protected $actionModel;
    protected $feePeriodModel;
    protected $feeLedgerModel;
    protected $checkinModel;
    protected $placeModel;
    protected $ledgerRoomModel;
    protected $ledgerCheckinModel;

    public function __construct()
    {
        $this->redis = alone_redis();
        $this->redis->select(0);

        $this->actionModel = new Action();
        $this->feePeriodModel = new FeePeriod();
        $this->feeLedgerModel = new FeeLedger();
        $this->checkinModel = new CheckinRecord();
        $this->placeModel = new Place();
        $this->ledgerRoomModel = new LedgerRoom();
        $this->ledgerCheckinModel = new LedgerCheckin();
    }

    public function checkout(array $param, array $user)
    {
        $checkin = $this->checkinModel
            ->whereIn('STATE', ['CHECKIN', 'WAIT_CHECKOUT'])
            ->find($param['ID']);
        if (empty($checkin)) {
            app_exception('当前未入住');
        }
        unset($param['ID']);

        $endTimeStr = $param['CHECKOUT_DATE'] ?? date('Y-m-d 23:59:59');
        $cache = $this->redis->get(sprintf(BaseCache::fee_emp, $checkin['PERSON_ID']));
        if (empty($cache)) {
            app_exception('费用数据异常');
        }
        $data = json_decode($cache, true);

        Db::startTrans();
        try {
            $room = $this->placeModel->where('ID', $checkin['ROOM_ID'])->find();
            if (in_array($room['LINK_TYPE'], Sys::RoomFeeCal)) {
                //计费周期
                $time = date('Y-m-d H:i:s');
                foreach ($data as $item) {
                    $ledger = [];
                    $period = [
                        'NAME' => $item['person_id'],
                        'BEGIN_TIME' => $item['begin_time'],
                        'END_TIME' => $item['end_time'],
                        'DAYS' => $item['day'],
                        'CREATE_TIME' => $time,
                    ];
                    $periodId = $this->feePeriodModel->insertGetId($period);
                    if (!$periodId) {
                        throw new Exception('费用周期异常');
                    }
                    //动作
                    $action = [
                        'E_ID' => $item['check_id'],
                        'E_TYPE' => $item['person_type'] == 'TEMP_PERSON' ? 'VISITOR' : 'EMPLOYEE', //员工
                        'NAME' => $item['person_id'],
                        'FEE_PERIOD_ID' => $periodId,
                        'CREATE_TIME' => $time,
                        'STATUS' => 'CAL_YES',
                    ];
                    $actionId = $this->actionModel->insertGetId($action);
                    if (!$actionId) {
                        throw new Exception('费用操作异常');
                    }
                    //费用台账
                    $ledger[] = [
                        'E_ID' => $action['E_ID'],
                        'E_TYPE' => $action['E_TYPE'],
                        'BUSI_TYPE' => 'ELECTRIC_OUT',
                        'ACTION_ID' => $actionId,
                        'RECORD_DATA' => $item['pay'],
                        'CREATE_TIME' => $time,
                    ];
                    if (!empty($item['sub']) && $item['sub'] > 0) {
                        //补贴金额记录
                        $ledger[] = [
                            'E_ID' => $action['E_ID'],
                            'E_TYPE' => $action['E_TYPE'],
                            'BUSI_TYPE' => 'ELECTRIC_SUBSIDY',
                            'ACTION_ID' => $actionId,
                            'RECORD_DATA' => $item['sub'],
                            'CREATE_TIME' => $time,
                        ];
                    }

                    $rs0 = $this->feeLedgerModel->insertAll($ledger);
                    if (!$rs0) {
                        throw new Exception('账单生成失败');
                    }
                }
            }

            //退宿记录
            $param['STATE'] = 'CHECKOUT';
            $rs1 = $checkin->save($param);
            if (!$rs1) {
                throw new Exception('退宿操作失败，请稍后再试');
            }
            //房间电费记录新增
            if (in_array($room['LINK_TYPE'], Sys::RoomFeeLog) && empty($param['ELECTRIC'])) {
                $feeNum = $this->redis->get(sprintf(BaseCache::fee_num, $checkin['PERSON_ID']));
                ElectricService::instance()->eleHandle($room->toArray(), $feeNum, $endTimeStr);
            }

            Db::commit();

            //处理房间床位状态
            CheckinService::instance()->setRoomStatus($checkin['ROOM_ID'], $checkin['BED_ID'],'checkout');
            //退宿钉钉通知
//            if (!empty($checkin['FLOW_ID'])) {
//                $dingData = [
//                    'flowId' => $checkin['FLOW_ID'],
//                    'authId' => 'DT00241112143412180002',
//                    'auditUserNo' => $user['userNo'] ?? '',
//                    'auditResult' => 'AGREE',
//                    'auditOpinion' => '同意',
//                ];
//                $rsL = Kww::dingPush($dingData, $user['tokenId'] ?? '');
//            }

            return true;
        } catch (Exception $e) {
            Db::rollback();
            app_exception($e->getMessage());
        }

        return false;
    }

    public function empList(string $orgId, array $param)
    {
        $object = $this->ledgerCheckinModel
            ->field('ID,ROOM_NAME,PERSON_ID,HOUSE_TYPE,RECORD_DATA,BEGIN_TIME,END_TIME,CHECKIN_DATE,CHECKOUT_DATE,CREATE_TIME');

        if (!empty($orgId)) {
            $object->where("ORG_ID", $orgId);
        }
        if (!empty($param['PERSON_ID'])) {
            $object->where("PERSON_ID",'like', '%'.$param['PERSON_ID'].'%');
        }
        if (!empty($param['ROOM_NAME'])) {
            $object->where("ROOM_NAME",'like', '%'.$param['ROOM_NAME'].'%');
        }
        if (!empty($param['HOUSE_TYPE'])) {
            $object->where("HOUSE_TYPE", $param['HOUSE_TYPE']);
        }
        if (!empty($param['BEGIN_TIME'])) {
            $object->where("END_TIME", '>=', $param['BEGIN_TIME']);
        }
        if (!empty($param['END_TIME'])) {
            $object->where("END_TIME", '<=', $param['END_TIME']);
        }

        $list = $object
            ->order('CREATE_TIME', 'desc')
            ->paginate(['list_rows' => $param['page_size'], 'page' => $param['page']])
            ->toArray();

        $checkinService = new CheckinService();
        foreach ($list['data'] as &$v) {
            if (is_numeric($v['PERSON_ID'])) {
                $emp = $checkinService->getVisitor($v['PERSON_ID']);
                $v['PERSON_ID'] = '';
            } else {
                $emp = $checkinService->getEmpCache($v['PERSON_ID']);
            }

            $v['EMP_NAME'] = $emp['name'] ?? '';
            $v['PERSON_LEVEL'] = $emp['rankName'] ?? '';
        }

        return $list;
    }

    public function roomList(string $orgId, array $param)
    {
        $object = $this->ledgerRoomModel
            ->field('ID,ROOM_NAME,HOUSE_TYPE,RECORD_DATA,BEGIN_TIME,END_TIME,CREATE_TIME');

        if (!empty($orgId)) {
            $object->where("ORG_ID", $orgId);
        }
        if (!empty($param['ROOM_NAME'])) {
            $object->where("ROOM_NAME",'like', '%'.$param['ROOM_NAME'].'%');
        }
        if (!empty($param['HOUSE_TYPE'])) {
            $object->where("HOUSE_TYPE", $param['HOUSE_TYPE']);
        }
        if (!empty($param['BEGIN_TIME'])) {
            $object->where("END_TIME", '>=', $param['BEGIN_TIME']);
        }
        if (!empty($param['END_TIME'])) {
            $object->where("END_TIME", '<=', date('Y-m-d 23:59:59', strtotime($param['END_TIME'])));
        }

        $list = $object
            ->order('CREATE_TIME', 'desc')
            ->paginate(['list_rows' => $param['page_size'], 'page' => $param['page']])
            ->toArray();
        foreach ($list['data'] as &$val) {
            $val['RECORD_DATA'] = bcdiv($val['RECORD_DATA'], 100, 2);
        }

        return $list;
    }

    /**
     * 房间电费导入
     * @param string $orgId
     * @param string $file
     * @return array
     * DateTime: 2024-06-06 10:59
     */
    public function import(string $orgId, string $file)
    {
        $filePath = CommonService::instance()->getObject($file);

        if (!is_file($filePath)) {
            app_exception('上传文件未找到');
        }
        //实例化reader
        $ext = pathinfo($filePath, PATHINFO_EXTENSION);
        if (!in_array($ext, ['csv', 'xls', 'xlsx'])) {
            app_exception('未知的文件格式');
        }
        if ($ext === 'csv') {
            $fileO = fopen($filePath, 'r');
            $filePath = tempnam(sys_get_temp_dir(), 'import_csv');
            $fp = fopen($filePath, "w");
            $n = 0;
            while ($line = fgets($fileO)) {
                $line = rtrim($line, "\n\r\0");
                $encoding = mb_detect_encoding($line, ['utf-8', 'gbk', 'latin1', 'big5']);
                if ($encoding != 'utf-8') {
                    $line = mb_convert_encoding($line, 'utf-8', $encoding);
                }
                if ($n == 0 || preg_match('/^".*"$/', $line)) {
                    fwrite($fp, $line . "\n");
                } else {
                    fwrite($fp, '"' . str_replace(['"', ','], ['""', '","'], $line) . "\"\n");
                }
                $n++;
            }
            fclose($fileO) || fclose($fp);

            $reader = new Csv();
        } elseif ($ext === 'xls') {
            $reader = new Xls();
        } else {
            $reader = new Xlsx();
        }

        //操作条数
        $error = $success = $all = 0;

        //加载文件
        if (!$PHPExcel = $reader->load($filePath)) {
            app_exception('未知的文件格式');
        }
        $currentSheet = $PHPExcel->getSheet(0);  //读取文件中的第一个工作表
        $allRow = $currentSheet->getHighestRow(); //取得一共有多少行

        $errArr = $calArr = [];
        for ($currentRow = 2; $currentRow <= $allRow; $currentRow++) {
            $roomC = trim($currentSheet->getCellByColumnAndRow(1, $currentRow)->getValue());
            $number = trim($currentSheet->getCellByColumnAndRow(3, $currentRow)->getValue());
            $all++;
            if (empty($number)) continue;

            if (strlen($roomC) == 4) {
                $attr = substr($roomC, 0 ,1);
                $arr = [1=>'A',2=>'B',4=>'D',5=>'E'];
                $house = $arr[$attr] ?? 'C';
                $room = substr($roomC, 1);
            } else {
                $house = 'C';
                $room = $roomC;
            }
            $roomStr = "$house-$room";
            //todo:导入11月电费暂定
            $end = date('Y-m-28 23:59:59');
            $roomId = $this->placeModel
                ->where('NO', $roomStr)
                ->value('ID');

            if (!$roomId) {
                $err_msg = '房间信息不存在';
                $errArr[] = compact('roomC', 'number','err_msg');
                $error++;
                continue;
            }

            //去重
            $exist = $this->feePeriodModel
                ->where([
                    'NAME' => $roomStr,
                    'END_TIME' => $end
                ])
                ->value('ID');
            if (!empty($exist)) {
                $err_msg = '重复导入';
                $errArr[] = compact('roomC', 'number','err_msg');
                $error++;
                continue;
            }
            //宿舍上个结算日
            $roomPre = $this->actionModel
                ->alias('a')
                ->join('dor_fee_period fp', 'fp.ID=a.FEE_PERIOD_ID')
                ->join('dor_fee_ledger fl', 'fl.ACTION_ID=a.ID')
                ->where('a.E_TYPE', 'ROOM')
                ->where('a.E_ID', $roomId)
                ->order('fl.RECORD_DATA', 'desc')
                ->field('a.ID,fp.END_TIME,fl.RECORD_DATA')
                ->find();

            //周期电量差
            if (!empty($roomPre['RECORD_DATA'])) {
                $eleRange = bcsub($number, bcdiv($roomPre['RECORD_DATA'], 100, 2), 2);
                if ($eleRange < 0) {
                    app_exception($roomC.'电费低于记录值');
                }
            }

            if (!empty($roomPre['END_TIME'])) {
                $roomStart = date('Y-m-d', strtotime("+1 day",strtotime($roomPre['END_TIME'])));
            } else {
                $roomStart = date('Y-m-01');
            }
            //写入数据

            $day = get_day($roomStart, $end);
            if ($day < 0) {
                app_exception($roomC.'抄表日期异常');
            }
            $time = date('Y-m-d H:i:s');
            Db::startTrans();
            try {
                $period = [
                    'NAME' => $roomStr,
                    'BEGIN_TIME' => $roomStart,
                    'END_TIME' => $end,
                    'DAYS' => $day,
                    'CREATE_TIME' => $time,
                ];

                $periodId = $this->feePeriodModel->insertGetId($period);
                if (!$periodId) {
                    throw new Exception('费用周期异常');
                }

                $action = [
                    'E_ID' => $roomId,
                    'E_TYPE' => 'ROOM', //员工
                    'NAME' => $roomStr,
                    'FEE_PERIOD_ID' => $periodId,
                    'CREATE_TIME' => $time,
                ];
                $actionId = $this->actionModel->insertGetId($action);
                if (!$actionId) {
                    throw new Exception('费用操作异常');
                }
                //费用台账
                $ledger = [
                    'E_ID' => $action['E_ID'],
                    'E_TYPE' => $action['E_TYPE'],
                    'BUSI_TYPE' => 'ELECTRIC_NUM',
                    'ACTION_ID' => $actionId,
                    'RECORD_DATA' => bcmul($number, 100),
                    'CREATE_TIME' => $time,
                ];

                $rs0 = $this->feeLedgerModel->insert($ledger);
                if (!$rs0) {
                    throw new Exception('账单生成失败');
                }
                Db::commit();
                $success++;
                //电费计算数据
//                $calArr[] = [
//                    'ROOM_ID' => $roomId,
//                    'BEGIN_TIME' => $roomStart,
//                    'END_TIME' => $end.' 23:59:59',
//                    'RECORD_DATA' => $number,
//                ];
            } catch (Exception $e) {
                Db::rollback();
                $err_msg = $e->getMessage();
                $errArr[] = compact('roomC', 'number','err_msg');
                $error++;
                continue;
            }
        }
        //删除上传文件
        unlink($filePath);

        //电费更新
//        if (!empty($calArr)) {
//            ElectricService::instance()->calRoom($orgId, $calArr);
//        }
        //导出失败记录
        $errData = [];
        if (!empty($errArr)) {
            $header = ['宿舍号','本月度数','失败原因'];
            $errData = CommonService::instance()->putExcel($header, $errArr, '导入失败记录');
        }

        $msg = sprintf("本次上传共%d条，成功%d条，失败%d条", $all, $success, $error);
        return array_merge(['MSG'=>$msg], $errData);

    }

    /**
     * 电费明细导出
     * @param string $orgId
     * @param array $param
     * @return mixed
     * DateTime: 2024-07-29 10:16
     */
    public function export(string $orgId, array $param)
    {
        $object = $this->ledgerCheckinModel
            ->field('ID,ROOM_NAME,PERSON_ID,HOUSE_TYPE,RECORD_DATA,BEGIN_TIME,END_TIME,CHECKIN_DATE,CHECKOUT_DATE,CREATE_TIME');

        if (!empty($orgId)) {
            $object->where("ORG_ID", $orgId);
        }
        if (!empty($param['PERSON_ID'])) {
            $object->where("PERSON_ID", $param['PERSON_ID']);
        }
        if (!empty($param['ROOM_NAME'])) {
            $object->where("ROOM_NAME", $param['ROOM_NAME']);
        }
        if (!empty($param['HOUSE_TYPE'])) {
            $object->where("HOUSE_TYPE", $param['HOUSE_TYPE']);
        }
        if (!empty($param['BEGIN_TIME'])) {
            $object->where("BEGIN_TIME", '>=', $param['BEGIN_TIME']);
        }
        if (!empty($param['END_TIME'])) {
            $object->where("END_TIME", '<=', $param['END_TIME']);
        }

        $list = $object
            ->order('CREATE_TIME', 'asc')
            ->select();
        $list = collection($list)->toArray();

        $data = [];
        $checkinService = new CheckinService();
        foreach ($list as &$v) {
            if (is_numeric($v['PERSON_ID'])) {
                $emp = $checkinService->getVisitor($v['PERSON_ID']);
                $v['PERSON_ID'] = '';
            } else {
                $emp = $checkinService->getEmpCache($v['PERSON_ID']);
            }

            $data[] = [
                'NAME' => $emp['name'] ?? '',
                'PERSON_ID' => $v['PERSON_ID'],
                'PERSON_LEVEL' => $emp['rankName'] ?? '',
                'HOUSE_TYPE' => $v['HOUSE_TYPE'],
                'ROOM_NAME' => $v['ROOM_NAME'],
                'CHECKIN_DATE' => $v['CHECKIN_DATE'],
                'BEGIN_TIME' => $v['BEGIN_TIME'],
                'END_TIME' => $v['END_TIME'],
                'RECORD_DATA' => bcdiv($v['RECORD_DATA'], 100, 2),
            ];
        }

        //上传excel
        $header = ['姓名','工号','级别','入住栋数','入住房间','入住日期','起始日期','结束日期','应缴金额'];
        return CommonService::instance()->putExcel($header, $data, date('Y-m-d').'电费记录');
    }

    public function editMulti(array $param)
    {
        $rs0 = $this->feeLedgerModel->saveAll($param);
        if ($rs0 === false) {
            app_exception('操作失败');
        }

        return true;
    }

    /**
     * 电费按月导出
     * @param string $orgId
     * @param array $param
     * @return mixed
     * DateTime: 2024-06-27 21:22
     */
    public function exportMonth(string $orgId, array $param)
    {
        $object = $this->ledgerCheckinModel
            ->field('PERSON_ID,SUM(RECORD_DATA) RECORD_DATA');

        if (!empty($orgId)) {
            $object->where("ORG_ID", $orgId);
        }
        if (!empty($param['PERSON_ID'])) {
            $object->where("PERSON_ID", $param['PERSON_ID']);
        }
        $month = $param['MONTH'] ?? date('Y-m', strtotime('-1 month'));
        $mStart = date('Y-m-01 00:00:00', strtotime($month));
        $mEnd = date('Y-m-t 23:59:59', strtotime($month));
        $object->whereBetween("END_TIME", [$mStart, $mEnd]);

        $list = $object
            ->group('PERSON_ID')
            ->select();
        $list = collection($list)->toArray();

        $data = [];
        $checkinService = new CheckinService();
        foreach ($list as &$v) {
            if (is_numeric($v['PERSON_ID'])) {
                $emp = $checkinService->getVisitor($v['PERSON_ID']);
                $v['PERSON_ID'] = '';
            } else {
                $emp = $checkinService->getEmpCache($v['PERSON_ID']);
            }

            $data[] = [
                'NAME' => $emp['name'] ?? '',
                'PERSON_ID' => $v['PERSON_ID'],
                'PERSON_LEVEL' => $emp['rankName'] ?? '',
                'RECORD_DATA' => bcdiv($v['RECORD_DATA'], 100, 2),
            ];
        }

        //上传excel
        $header = ['姓名','工号','级别','应缴金额'];
        return CommonService::instance()->putExcel($header, $data, $month.'电费记录');
    }
}