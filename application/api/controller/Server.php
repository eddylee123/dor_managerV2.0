<?php


namespace app\api\controller;


use app\api\library\OrderMq;
use app\api\model\config\Config;
use app\api\model\fee\Action;
use app\api\model\fee\FeeLedger;
use app\api\model\fee\FeePeriod;
use app\api\model\place\Place;
use app\api\model\place\PlaceProp;
use app\api\model\place\PlaceRelation;
use app\api\model\record\CheckinRecord;
use app\api\model\record\Visitor;
use app\api\service\app_order\OrderService;
use app\api\service\fee\ElectricService;
use app\api\service\server\MqService;
use app\api\service\user\CheckinService;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use think\Db;
use think\Exception;
use think\Request;

class Server
{
    protected $placeModel;
    protected $placePropModel;
    protected $placeRelModel;
    protected $configModel;
    protected $checkinModel;
    protected $visitorModel;
    protected $actionModel;
    protected $feePeriodModel;
    protected $feeLedgerModel;

    public function __construct()
    {
        $this->placeModel = new Place();
        $this->placePropModel = new PlaceProp();
        $this->placeRelModel = new PlaceRelation();
        $this->configModel = new Config();
        $this->checkinModel = new CheckinRecord();
        $this->visitorModel = new Visitor();
        $this->actionModel = new Action();
        $this->feePeriodModel = new FeePeriod();
        $this->feeLedgerModel = new FeeLedger();
    }

    public function test()
    {
        (new OrderMq())->consumer();
    }

    /**
     * 初始化新增房间床位和入住人员
     * DateTime: 2024-04-28 13:32
     */
    public function initEmp()
    {
        $roomT = $this->configModel->getConf('06', 'ROOM_TYPE');
        $roomT = array_flip($roomT);
        $personT = $this->configModel->getConf('06', 'PERSON_TYPE');
        $personT = array_flip($personT);

        $filePath = 'C:\Users\kww\Desktop\项目文档\宿舍管理系统\数据初始化\E.xlsx';
        $reader = new Xlsx();
        if (!$PHPExcel = $reader->load($filePath)) {
            app_exception('未知的文件格式');
        }
        $currentSheet = $PHPExcel->getSheet(1);  //读取文件中的第一个工作表
        $allRow = $currentSheet->getHighestRow(); //取得一共有多少行

        $time = date('Y-m-d H:i:s');
        $room = $house = '';
        $up = true;
        $keyArr = $keyEndArr = [];
        for ($currentRow = 4; $currentRow <= $allRow; $currentRow++) {
            $keyEnd = intval($currentSheet->getCellByColumnAndRow(2, $currentRow)->getValue());
            $houseC = trim($currentSheet->getCellByColumnAndRow(3, $currentRow)->getValue());
            $room = trim($currentSheet->getCellByColumnAndRow(5, $currentRow)->getValue());
            $roomType = trim($currentSheet->getCellByColumnAndRow(6, $currentRow)->getValue());
            $bed = trim($currentSheet->getCellByColumnAndRow(7, $currentRow)->getValue());
            $sexC = trim($currentSheet->getCellByColumnAndRow(8, $currentRow)->getValue());
            $emp = trim($currentSheet->getCellByColumnAndRow(9, $currentRow)->getValue());
            $name = trim($currentSheet->getCellByColumnAndRow(10, $currentRow)->getValue());
            $checkinTime = trim($currentSheet->getCellByColumnAndRow(11, $currentRow)->getValue());
            $tel = trim($currentSheet->getCellByColumnAndRow(12, $currentRow)->getValue());
            $key = intval($currentSheet->getCellByColumnAndRow(15, $currentRow)->getValue());
            $idCard = intval($currentSheet->getCellByColumnAndRow(16, $currentRow)->getValue());
            $remark = trim($currentSheet->getCellByColumnAndRow(21, $currentRow)->getValue());

            if (empty($room)) continue;
//            var_dump($idCard);
            !empty($houseC) && $house = substr($houseC, 0, 1);
            !empty($checkinTime) && $checkinTime = format_time($checkinTime);

            $roomId = $this->placeModel->where('NO',"$house-$room")->value('ID');
//            $bedId = $this->placeModel->where('NO',"$house-$room-$bed")->value('ID');
//            if (empty($roomId) || empty($bedId)) {
//                continue;
//            }

//            Db::startTrans();
            try {
                empty($keyArr["$house-$room"]) && $keyArr["$house-$room"] = 0;
                if (empty($roomId)) {
                    //房间
                    $roomData = [
                        'NO' => "$house-$room",
                        'NAME' => "$house-$room",
                        'SEQ' => (int)$currentRow,
                        'ORG_ID' => '06',
                        'TYPE' => 'ROOM',
                        'LINK_TYPE' => $roomT[$roomType] ?? '13',
                        'HOUSE_TYPE' => $house,
                        'STATUS' => 'EMPTY',
                        'CREATE_TIME' => $time
                    ];
                    $roomId = $this->placeModel->insertGetId($roomData);
                    if (!$roomId) {
                        throw new Exception();
                    }
                    $propData = [
                        'SHOW_NAME' => 'ROOM_INFO',
                        'FIELD_NAME' => "$house-$room",
                        'FIELD_VALUE' => json_encode(['SEX'=>$sexC=='男'?1:0]),
                    ];
                    $propId = $this->placePropModel->insert($propData);
                    if (!$propId) {
                        throw new Exception();
                    }
                    //房间钥匙初始化
                    !empty($keyEnd) && $keyEndArr["$house-$room"] = (int)$keyEnd;
                }
                if (!empty($bed)) {
                    $bedId = $this->placeModel->where('NO',"$house-$room-$bed")->value('ID');
                    if (empty($bedId)) {
                        //床位
                        if ($name === "0") {
                            $lt = 'MISC';
                        } elseif (strpos($roomType, '夫妻') !== false) {
                            $lt = 'MULTI';
                        } else {
                            $lt = $up ? 'UP' : 'DOWN';
                            $up = !$up;
                        }
                        $bedData = [
                            'NO' => "$house-$room-$bed",
                            'NAME' => '床位' . $bed,
                            'SEQ' => (int)$bed,
                            'ORG_ID' => '06',
                            'TYPE' => 'BED',
                            'LINK_TYPE' => $lt,
                            'HOUSE_TYPE' => $house,
                            'STATUS' => !empty($emp) ? 'USED' : 'UNUSED',
                            'CREATE_TIME' => $time
                        ];
                        $bedId = $this->placeModel->insertGetId($bedData);
                        if (!$bedId) {
                            throw new Exception();
                        }
                        //关联
                        $relData = [
                            'A_ID' => $roomId,
                            'B_ID' => $bedId,
                            'RELATION_TYPE' => 'ROOM_BED',
                            'CREATE_TIME' => $time
                        ];
                        $relId = $this->placeRelModel->insert($relData);
                        if (!$relId) {
                            throw new Exception();
                        }
                    } else {
//                        var_dump($bedId);
                    }
                    //入住
                    if (!empty($checkinTime)) {
                        if (!empty($emp)) {
                            //员工
                            $check = $this->checkinModel
                                ->where('PERSON_ID',$emp)
                                ->whereIn('STATE', ['CHECKIN', 'WAIT_CHECKOUT'])
                                ->value('ID');
                            if(!empty($check)) continue;

                            $checkinData = [
                                'ROOM_ID' => $roomId,
                                'BED_ID' => $bedId,
                                'PERSON_ID' => $emp,
                                'PERSON_TYPE' => 'BASE_PERSON',
                                'CHECKIN_DATE' => format_time($checkinTime),
                                'ASSIGN_KEYS' => $key,
                                'RETURN_KEYS' => 0,
                                'STATE' => 'CHECKIN',
                                'ORG_ID' => '06',
                                'REMARK' => $remark ?? '',
                                'CREATE_TIME' => $time
                            ];
                        } elseif (!empty($idCard)) {
                            //访客
                            $visitId = $this->visitorModel
                                ->where('ID_CARD', $idCard)
                                ->value('ID');
                            if (empty($visitId)) continue;
                            $check = $this->checkinModel
                                ->where('PERSON_ID',$visitId)
                                ->whereIn('STATE', ['CHECKIN', 'WAIT_CHECKOUT'])
                                ->value('ID');
                            if(!empty($check)) continue;

                            $visitData = [
                                'USERNAME' => $name,
                                'ID_CARD' => $idCard,
                                'TEL' => $tel,
                                'SEX' => $sexC,
                                'SOURCE' => $roomType,
                                'CREATE_TIME' => date('Y-m-d H:i:s'),
                            ];
                            //是否存在旧记录
                            $visitInfo = $this->visitorModel
                                ->where('ID_CARD', $idCard)
                                ->find();
                            if (!empty($visitInfo)) {
                                $rs1 = $this->visitorModel
                                    ->where('ID_CARD', $idCard)
                                    ->update($visitData);
                                if (!$rs1) {
                                    throw new Exception('访客信息操作失败');
                                }
                                $visitId = $visitInfo['ID'];
                            } else {
                                $visitId = $this->visitorModel->insertGetId($visitData);
                            }

                            $checkinData = [
                                'ROOM_ID' => $roomId,
                                'BED_ID' => $bedId,
                                'PERSON_ID' => $visitId,
                                'PERSON_TYPE' => 'TEMP_PERSON',
                                'CHECKIN_DATE' => format_time($checkinTime),
                                'ASSIGN_KEYS' => $key,
                                'RETURN_KEYS' => 0,
                                'STATE' => 'CHECKIN',
                                'ORG_ID' => '06',
                                'REMARK' => $remark ?? '',
                                'CREATE_TIME' => $time
                            ];
                        }
                        var_dump($checkinData);
                        $checkin = $this->checkinModel->insert($checkinData);
//                        if (!$checkin) {
//                            throw new Exception();
//                        }
                    }
                }

//                Db::commit();
                //使用钥匙数累加
                $keyArr["$house-$room"] += $key;

            } catch (Exception $e) {
                echo $currentRow.'行错误:'.$e->getMessage().PHP_EOL;
//                Db::rollback();
                exit();
//                continue;
            }
        }

        if (!empty($keyEndArr)) {
            //房间钥匙更新
            foreach ($keyEndArr as $no => $it1) {
                //查询
                $keys = $keyArr[$no] ?? 0;
                $keyNum = $it1 + $keys;
                if ($keyNum > 0) {
                    $value = $this->placePropModel->where('FIELD_NAME', $no)->value('FIELD_VALUE');
                    if (empty($value)) continue;
                    $val = json_decode($value, true);
                    $propD = array_merge(['KEYS_NUM' => $keyNum], $val);
                    $this->placePropModel->where('FIELD_NAME', $no)->update(['FIELD_VALUE' => json_encode($propD)]);
                }
            }
        }

        echo 'success';exit;
    }

    /**
     * 退宿更新
     * DateTime: 2024-09-03 9:47
     */
    public function checkout()
    {

        $filePath = 'C:\Users\kww\Desktop\项目文档\宿舍管理系统\数据初始化2\11月新进及退宿.xlsx';
        $reader = new Xlsx();
        if (!$PHPExcel = $reader->load($filePath)) {
            app_exception('未知的文件格式');
        }
        $currentSheet = $PHPExcel->getSheet(1);  //读取文件中的第一个工作表
        $allRow = $currentSheet->getHighestRow(); //取得一共有多少行

        $time = date('Y-m-d H:i:s');
        $Data = [];
        for ($currentRow = 3; $currentRow <= $allRow; $currentRow++) {
            $outDate = trim($currentSheet->getCellByColumnAndRow(2, $currentRow)->getValue());
            $emp = trim($currentSheet->getCellByColumnAndRow(6, $currentRow)->getValue());
            $remark = trim($currentSheet->getCellByColumnAndRow(10, $currentRow)->getValue());
            $inDate = trim($currentSheet->getCellByColumnAndRow(11, $currentRow)->getValue());
            $number = trim($currentSheet->getCellByColumnAndRow(12, $currentRow)->getValue());
            !empty($outDate) && $outDate = format_time($outDate);
            !empty($inDate) && $inDate = format_time($inDate);

            $check = $this->checkinModel
                ->where('PERSON_ID',$emp)
                ->whereIn('STATE', ['CHECKIN', 'WAIT_CHECKOUT'])
                ->field('ID,ROOM_ID,BED_ID')
                ->find();

            if (!empty($check)) {
                $Data[] = [
                    'ID' => $check['ID'],
                    'CHECKOUT_DATE' => $outDate,
                    'REMARK' => $remark,
                    'STATE' => 'CHECKOUT',
                ];

                //计费周期
                Db::startTrans();
                try {
                    $period = [
                        'NAME' => $emp,
                        'BEGIN_TIME' => $inDate,
                        'END_TIME' => $outDate,
                        'DAYS' => get_day($inDate, $outDate),
                        'CREATE_TIME' => $time,
                    ];
                    $periodId = $this->feePeriodModel->insertGetId($period);
                    if (!$periodId) {
                        throw new Exception('周期异常');
                    }
                    //动作
                    $action = [
                        'E_ID' => $check['ID'],
                        'E_TYPE' =>'EMPLOYEE', //员工
                        'NAME' => $emp,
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
                        'BUSI_TYPE' => 'ELECTRIC_FEE',
                        'ACTION_ID' => $actionId,
                        'RECORD_DATA' => $number > 0 ? bcmul($number, 100) : 0,
                        'CREATE_TIME' => $time,
                    ];

                    $rs0 = $this->feeLedgerModel->insert($ledger);
                    if (!$rs0) {
                        throw new Exception('账单生成失败');
                    }
                    Db::commit();
                } catch (Exception $e) {
                    Db::rollback();
                    app_exception($emp.$e->getMessage());
                }
                CheckinService::instance()->setRoomStatus($check['ROOM_ID'], $check['BED_ID'],'checkout');

            }

        }

        $this->checkinModel->allowField(true)->replace()->saveAll($Data);;
        echo 'success';
    }

    public function checkoutVisit()
    {

        $filePath = 'C:\Users\kww\Desktop\项目文档\宿舍管理系统\数据初始化\访客退宿.xlsx';
        $reader = new Xlsx();
        if (!$PHPExcel = $reader->load($filePath)) {
            app_exception('未知的文件格式');
        }
        $currentSheet = $PHPExcel->getSheet(0);  //读取文件中的第一个工作表
        $allRow = $currentSheet->getHighestRow(); //取得一共有多少行

        $time = date('Y-m-d H:i:s');
        $Data = [];
        for ($currentRow = 3; $currentRow <= $allRow; $currentRow++) {
            $outDate = trim($currentSheet->getCellByColumnAndRow(1, $currentRow)->getValue());
            $idCard = trim($currentSheet->getCellByColumnAndRow(12, $currentRow)->getValue());
            $remark = trim($currentSheet->getCellByColumnAndRow(13, $currentRow)->getValue());
            $inDate = trim($currentSheet->getCellByColumnAndRow(14, $currentRow)->getValue());
            $number = trim($currentSheet->getCellByColumnAndRow(15, $currentRow)->getValue());
            !empty($outDate) && $outDate = format_time($outDate);
            !empty($inDate) && $inDate = format_time($inDate);

            if (empty($idCard)) continue;

            $visitId = $this->visitorModel
                ->where('ID_CARD', $idCard)
                ->value('ID');
            if (empty($visitId)) continue;

            $check = $this->checkinModel
                ->where('PERSON_ID',$visitId)
                ->whereIn('STATE', ['CHECKIN', 'WAIT_CHECKOUT'])
                ->field('ID,ROOM_ID,BED_ID')
                ->find();

            if (!empty($check)) {
                $Data[] = [
                    'ID' => $check['ID'],
                    'CHECKOUT_DATE' => $outDate,
                    'REMARK' => $remark,
                    'STATE' => 'CHECKOUT',
                ];

                //计费周期
                Db::startTrans();
                try {
                    $period = [
                        'NAME' => $idCard,
                        'BEGIN_TIME' => $inDate,
                        'END_TIME' => $outDate,
                        'DAYS' => get_day($inDate, $outDate),
                        'CREATE_TIME' => $time,
                    ];
                    $periodId = $this->feePeriodModel->insertGetId($period);
                    if (!$periodId) {
                        throw new Exception('周期异常');
                    }
                    //动作
                    $action = [
                        'E_ID' => $check['ID'],
                        'E_TYPE' =>'VISITOR', //员工
                        'NAME' => $idCard,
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
                        'BUSI_TYPE' => 'ELECTRIC_FEE',
                        'ACTION_ID' => $actionId,
                        'RECORD_DATA' => $number > 0 ? bcmul($number, 100) : 0,
                        'CREATE_TIME' => $time,
                    ];

                    $rs0 = $this->feeLedgerModel->insert($ledger);
                    if (!$rs0) {
                        throw new Exception('账单生成失败');
                    }
                    Db::commit();
                } catch (Exception $e) {
                    Db::rollback();
                    app_exception($idCard.$e->getMessage());
                }
                CheckinService::instance()->setRoomStatus($check['ROOM_ID'], $check['BED_ID'],'checkout');

            }

        }

        $this->checkinModel->allowField(true)->replace()->saveAll($Data);;
        echo 'success';
    }

    public function changeout()
    {
        $roomT = $this->configModel->getConf('06', 'ROOM_TYPE');
        $roomT = array_flip($roomT);

        $filePath = 'C:\Users\kww\Desktop\项目文档\宿舍管理系统\数据初始化\换宿.xlsx';
        $reader = new Xlsx();
        if (!$PHPExcel = $reader->load($filePath)) {
            app_exception('未知的文件格式');
        }
        $currentSheet = $PHPExcel->getSheet(5);  //读取文件中的第一个工作表
        $allRow = $currentSheet->getHighestRow(); //取得一共有多少行

        $time = date('Y-m-d H:i:s');
        $Data = [];
        $house = $room = '';
        for ($currentRow = 3; $currentRow <= $allRow; $currentRow++) {
            $outDate = trim($currentSheet->getCellByColumnAndRow(2, $currentRow)->getValue());
            $inRoomC = trim($currentSheet->getCellByColumnAndRow(3, $currentRow)->getValue());
            $outRoomC = trim($currentSheet->getCellByColumnAndRow(4, $currentRow)->getValue());
            $bed = trim($currentSheet->getCellByColumnAndRow(6, $currentRow)->getValue());
            $emp = trim($currentSheet->getCellByColumnAndRow(8, $currentRow)->getValue());
            $inDate = trim($currentSheet->getCellByColumnAndRow(12, $currentRow)->getValue());
            $number = trim($currentSheet->getCellByColumnAndRow(13, $currentRow)->getValue());
            !empty($outDate) && $outDate = format_time($outDate);
            !empty($inDate) && $inDate = format_time($inDate);

            $arr = [1=>'A',2=>'B',4=>'D',5=>'E'];
            if (strlen($inRoomC) == 4) {
                $attr = substr($inRoomC, 0 ,1);
                $house = $arr[$attr] ?? 'C';
                $room = substr($inRoomC, 1);
            } else {
                $house = 'C';
                $room = $inRoomC;
            }
            if (strlen($outRoomC) == 4) {
                $attr1 = substr($outRoomC, 0 ,1);
                $house0 = $arr[$attr1] ?? 'C';
                $room0 = substr($outRoomC, 1);
            } else {
                $house0 = 'C';
                $room0 = $outRoomC;
            }

            $bedId0 = $this->placeModel->where('NO',"$house0-$room0-$bed")->value('ID');
            $roomId = $this->placeModel->where('NO',"$house-$room")->value('ID');
            $bedId = $this->placeModel->where('NO',"$house-$room-$bed")->value('ID');
            if (empty($roomId) || empty($bedId) || empty($bedId0)) {
                continue;
            }
            $check = $this->checkinModel
                ->where('PERSON_ID',$emp)
                ->whereIn('STATE', ['CHECKIN', 'WAIT_CHECKOUT'])
                ->where('UPDATE_TIME','<', '2024-10-18')
                ->field('ID,ROOM_ID,BED_ID')
                ->order('id','desc')
                ->find();

            if (!empty($check) && $check['BED_ID'] != $bedId) {
                $Data[] = [
                    'ID' => $check['ID'],
                    'CHECKOUT_DATE' => $outDate,
                    'REMARK' => '换宿',
                    'STATE' => 'CHECKOUT',
                ];

                //退宿周期费用
                Db::startTrans();
                try {
                    $period = [
                        'NAME' => $emp,
                        'BEGIN_TIME' => $inDate,
                        'END_TIME' => date('Y-m-d 23:59:59', strtotime("-1 day",strtotime($outDate))),
                        'DAYS' => get_day($inDate, $outDate),
                        'CREATE_TIME' => $time,
                    ];
                    $periodId = $this->feePeriodModel->insertGetId($period);
                    if (!$periodId) {
                        throw new Exception('周期异常');
                    }
                    //动作
                    $action = [
                        'E_ID' => $check['ID'],
                        'E_TYPE' =>'EMPLOYEE', //员工
                        'NAME' => $emp,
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
                        'BUSI_TYPE' => 'ELECTRIC_FEE',
                        'ACTION_ID' => $actionId,
                        'RECORD_DATA' => $number > 0 ? bcmul($number, 100) : 0,
                        'CREATE_TIME' => $time,
                    ];

                    $rs0 = $this->feeLedgerModel->insert($ledger);
                    if (!$rs0) {
                        throw new Exception('账单生成失败');
                    }
                    Db::commit();
                } catch (Exception $e) {
                    Db::rollback();
                    app_exception($emp.$e->getMessage());
                }
                CheckinService::instance()->setRoomStatus($check['ROOM_ID'], $check['BED_ID'],'checkout');

                //新增入住
                $checkinNew = [
                    'ROOM_ID' => $roomId,
                    'BED_ID' => $bedId,
                    'PERSON_ID' => $emp,
                    'PERSON_TYPE' => 'BASE_PERSON',
                    'CHECKIN_DATE' => $outDate,
                    'ASSIGN_KEYS' => 0,
                    'RETURN_KEYS' => 0,
                    'ORG_ID' => '06',
                    'STATE' => 'CHECKIN',
                    'CHECK_ID' => str_join($check['ID']),
                    'CREATE_TIME' => $time
                ];
                $rs1 = $this->checkinModel->insert($checkinNew);
                if (!$rs1) {
                    throw new Exception($emp.'入住操作失败');
                }
            }

        }
        $this->checkinModel->allowField(true)->replace()->saveAll($Data);;
        echo 'success';
    }

    /**
     * 床位入住状态更新
     * DateTime: 2024-10-17 15:19
     */
    public function bedCheck()
    {
        Db::startTrans();
        try {
            //床位
            $bedList = $this->placeModel
                ->alias('a')
                ->join('dor_place_relation b', "a.ID=b.B_ID")
                ->where('a.TYPE', 'BED')
                ->where('a.LINK_TYPE','<>', 'MISC')
                ->field('b.A_ID ROOM_ID,a.ID BED_ID,a.NO,a.STATUS')
                ->select();
            $bedList = collection($bedList)->toArray();
            $unArr = array_filter($bedList, function ($it) {
                return $it['STATUS'] == 'UNUSED';
            });
            $unGroup = array_group_by($unArr, 'ROOM_ID');
            //入住
            $checkList = $this->checkinModel
                ->field('ID,ROOM_ID,BED_ID')
                ->whereIn('STATE', ['CHECKIN', 'WAIT_CHECKOUT'])
                ->select();
            $checkList = collection($checkList)->toArray();
            $checkBed = array_group_by($checkList, 'BED_ID');

            $bedArr = $checkArr = [];
            foreach ($bedList as $val) {
                $cb = $checkBed[$val['BED_ID']] ?? [];

                $bedArr[] = [
                    'ID' => $val['BED_ID'],
                    'STATUS' => empty($cb) ? 'UNUSED' : 'USED',
                ];
                //如果一个床位多个入住
                if (count($cb) > 1) {
                    foreach ($cb as $k=>$va) {
                        if ($k > 0) {
                            $un = $unGroup[$va['ROOM_ID']] ?? [];
                            if (empty($un)) continue;
                            $u = array_pop($un);
                            $checkArr[] = [
                                'ID' => $va['ID'],
                                'BED_ID' => $u['BED_ID'],
                            ];
                        }
                    }
                }
            }
//            var_dump($checkArr);exit();
            $rs1 = $rs2 = true;
            if (!empty($bedArr)) {
                $rs1 = $this->placeModel->saveAll($bedArr);
            }
            if (!empty($checkArr)) {
                $rs2 = $this->checkinModel->saveAll($checkArr);
            }
            if ($rs1 == false || $rs2 == false) {
                throw new Exception('数据更新异常');
            }
            Db::commit();
        } catch (Exception $e) {
            echo $e->getMessage().PHP_EOL;
            Db::rollback();
        }
        echo 'success';exit();
    }

    /**
     * 更新房间状态
     * DateTime: 2024-07-28 16:05
     */
    public function initRoom()
    {
        Db::startTrans();
        try {
            $bedList = $this->placeModel
                ->alias('a')
                ->join('dor_place_relation b', "a.ID=b.B_ID")
                ->where('a.TYPE', 'BED')
                ->where('a.LINK_TYPE','<>', 'MISC')
                ->field('b.A_ID,a.ID BED_ID,a.NO,a.STATUS')
                ->select();
            $bedList = collection($bedList)->toArray();
            $bedArr = $bedCnt = $bedInfo = [];
            foreach ($bedList as $val) {
                $bedArr[$val['A_ID']][] = $val;
            }

            foreach ($bedArr as $roomId => $v) {
                $used = array_filter($v, function ($item) {
                    return $item['STATUS'] == 'USED';
                });

                $bedCnt = [
                    'ALL' => count($v),
                    'NUM' => count($used),
                ];
                $subNull = count($v) - count($used);
                if ($subNull != count($v)) {
                    $status = $subNull == 0 ? 'FULL' : 'VACANT';
                    $rs = $this->placeModel->where('ID', $roomId)->update(['STATUS' => $status]);
                    if ($rs === false) {
                        throw new Exception();
                    }
                }
            }
            Db::commit();
        } catch (Exception $e) {
            echo $e->getMessage().PHP_EOL;
            Db::rollback();
        }
        echo 'success';
    }

    /**
     * 更新房间电费
     * DateTime: 2024-07-28 16:05
     */
    public function upElePre()
    {
        $index = Request::instance()->param('index', 3);

        $endTimeStr = '2025-04-28';
        $filePath = 'C:\Users\kww\Desktop\项目文档\宿舍管理系统\数据初始化\数据更新2025\房间初始化电量.xlsx';
        $reader = new Xlsx();
        if (!$PHPExcel = $reader->load($filePath)) {
            app_exception('未知的文件格式');
        }
        $currentSheet = $PHPExcel->getSheet($index);  //读取文件中的第一个工作表
        $allRow = $currentSheet->getHighestRow(); //取得一共有多少行

        $eleService = new ElectricService();
        $room = $house = '';
        for ($currentRow = 2; $currentRow <= $allRow; $currentRow++) {
            $roomC = trim($currentSheet->getCellByColumnAndRow(1, $currentRow)->getValue());
            $number = trim($currentSheet->getCellByColumnAndRow(3, $currentRow)->getValue());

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

            $roomInfo = $this->placeModel
                ->where('NO', "$house-$room")
                ->find();
            if (empty($roomInfo)) {
                continue;
            }

            $eleService->eleHandle($roomInfo->toArray(), $number, $endTimeStr);
        }
        echo 'success';
    }

    /**
     * 更新入住电费记录
     * DateTime: 2024-07-28 16:05
     */
    public function upEmpElePre()
    {
        $index = Request::instance()->param('index', 3);

        $filePath = 'C:\Users\kww\Desktop\项目文档\宿舍管理系统\数据初始化\数据更新2025\个人电费记录.xlsx';
        $reader = new Xlsx();
        if (!$PHPExcel = $reader->load($filePath)) {
            app_exception('未知的文件格式');
        }
        $currentSheet = $PHPExcel->getSheet($index);  //读取文件中的第一个工作表
        $allRow = $currentSheet->getHighestRow(); //取得一共有多少行

        $eleService = new ElectricService();
        $room = $house = '';
        for ($currentRow = 2; $currentRow <= $allRow; $currentRow++) {
            $roomC = trim($currentSheet->getCellByColumnAndRow(1, $currentRow)->getValue());
            $emp = trim($currentSheet->getCellByColumnAndRow(2, $currentRow)->getValue());
            $dayS = trim($currentSheet->getCellByColumnAndRow(3, $currentRow)->getValue());
            $dayE = trim($currentSheet->getCellByColumnAndRow(4, $currentRow)->getValue());
            $number = trim($currentSheet->getCellByColumnAndRow(5, $currentRow)->getValue());

            if (empty($emp)) continue;
            !empty($dayS) && $dayS = format_time($dayS);
            !empty($dayE) && $dayE = format_time($dayE);

            //入住记录
            $ck = $this->checkinModel
                ->where('PERSON_ID',$emp)
                ->order('ID','desc')
                ->field('ID,PERSON_TYPE')->find();
            if (empty($ck)) continue;

            //计费周期
            $time = date('Y-m-d H:i:s');
            Db::startTrans();
            try {
                $ledger = [];
                $period = [
                    'NAME' => $emp,
                    'BEGIN_TIME' => $dayS,
                    'END_TIME' => $dayE,
                    'DAYS' => get_day($dayS, $dayE),
                    'CREATE_TIME' => $time,
                ];
                $periodId = $this->feePeriodModel->insertGetId($period);
                if (!$periodId) {
                    throw new Exception('周期异常');
                }
                //动作
                $action = [
                    'E_ID' => $ck['ID'],
                    'E_TYPE' => $ck['PERSON_TYPE'] == 'TEMP_PERSON' ? 'VISITOR' : 'EMPLOYEE', //员工
                    'NAME' => $emp,
                    'FEE_PERIOD_ID' => $periodId,
                    'CREATE_TIME' => $time,
                ];
                $actionId = $this->actionModel->insertGetId($action);
                if (!$actionId) {
                    throw new Exception('费用操作异常');
                }
                //费用台账
                $ledger[] = [
                    'E_ID' => $action['E_ID'],
                    'E_TYPE' => $action['E_TYPE'],
                    'BUSI_TYPE' => 'ELECTRIC_FEE',
                    'ACTION_ID' => $actionId,
                    'RECORD_DATA' => $number > 0 ? bcmul($number, 100) : 0,
                    'CREATE_TIME' => $time,
                ];

                $rs0 = $this->feeLedgerModel->insertAll($ledger);
                if (!$rs0) {
                    throw new Exception('账单生成失败');
                }
                Db::commit();
            } catch (Exception $e) {
                Db::rollback();
                app_exception($emp.$e->getMessage());
            }
        }
        echo 'success';
    }


    /**
     * 跟新员工入住
     * DateTime: 2024-04-28 13:33
     */
    public function upEmp()
    {
        $index = Request::instance()->param('index', 0);
        $roomT = $this->configModel->getConf('06', 'ROOM_TYPE');
        $roomT = array_flip($roomT);
        $personT = $this->configModel->getConf('06', 'PERSON_TYPE');
        $personT = array_flip($personT);

        $filePath = 'C:\Users\kww\Desktop\项目文档\宿舍管理系统\数据初始化2\11月新进及退宿.xlsx';
        $reader = new Xlsx();
        if (!$PHPExcel = $reader->load($filePath)) {
            app_exception('未知的文件格式');
        }
        $currentSheet = $PHPExcel->getSheet($index);  //读取文件中的第一个工作表
        $allRow = $currentSheet->getHighestRow(); //取得一共有多少行

        $time = date('Y-m-d H:i:s');
        $room = $house = '';
        $count = 0;
        for ($currentRow = 4; $currentRow <= $allRow; $currentRow++) {
            $keyEnd = intval($currentSheet->getCellByColumnAndRow(2, $currentRow)->getValue());
            $inRoomC = trim($currentSheet->getCellByColumnAndRow(3, $currentRow)->getValue());
            $room = trim($currentSheet->getCellByColumnAndRow(5, $currentRow)->getValue());
            $roomType = trim($currentSheet->getCellByColumnAndRow(6, $currentRow)->getValue());
            $bed = trim($currentSheet->getCellByColumnAndRow(7, $currentRow)->getValue());
            $sexC = trim($currentSheet->getCellByColumnAndRow(8, $currentRow)->getValue());
            $emp = trim($currentSheet->getCellByColumnAndRow(9, $currentRow)->getValue());
            $name = trim($currentSheet->getCellByColumnAndRow(10, $currentRow)->getValue());
            $checkinTime = trim($currentSheet->getCellByColumnAndRow(11, $currentRow)->getValue());
            $tel = trim($currentSheet->getCellByColumnAndRow(12, $currentRow)->getValue());
            $key = intval($currentSheet->getCellByColumnAndRow(15, $currentRow)->getValue());
            $idCard = intval($currentSheet->getCellByColumnAndRow(16, $currentRow)->getValue());
            $remark = trim($currentSheet->getCellByColumnAndRow(21, $currentRow)->getValue());

            $arr = [1=>'A',2=>'B',4=>'D',5=>'E'];
            if (strlen($inRoomC) == 4) {
                $attr = substr($inRoomC, 0 ,1);
                $house = $arr[$attr] ?? 'C';
                $room = substr($inRoomC, 1);
            } else {
                $house = 'C';
                $room = $inRoomC;
            }
            if (strlen($outRoomC) == 4) {
                $attr1 = substr($outRoomC, 0 ,1);
                $house0 = $arr[$attr1] ?? 'C';
                $room0 = substr($outRoomC, 1);
            } else {
                $house0 = 'C';
                $room0 = $outRoomC;
            }

            $bedId0 = $this->placeModel->where('NO',"$house0-$room0-$bed")->value('ID');
            $roomId = $this->placeModel->where('NO',"$house-$room")->value('ID');
            $bedId = $this->placeModel->where('NO',"$house-$room-$bed")->value('ID');
            if (empty($roomId) || empty($bedId) || empty($bedId0)) {
                continue;
            }

//            Db::startTrans();
            try {
                //入住
                if (!empty($checkinTime)) {
                    if (!empty($emp)) {

                        $checkIs = $this->checkinModel
                            ->where(['PERSON_ID' => $emp])
                            ->value('ID');
                        if (!empty($checkIs)) {
                            continue;
                        }
                        //员工
                        $checkinData = [
                            'ROOM_ID' => $roomId,
                            'BED_ID' => $bedId,
                            'PERSON_ID' => $emp,
                            'PERSON_TYPE' => 'BASE_PERSON',
                            'CHECKIN_DATE' => format_time($checkinTime),
                            'ASSIGN_KEYS' => $key,
                            'RETURN_KEYS' => 0,
                            'STATE' => 'CHECKIN',
                            'ORG_ID' => '06',
                            'REMARK' => $remark ?? '',
                            'CREATE_TIME' => $time
                        ];
                    } elseif (!empty($idCard)) {
                        //访客
                        $visitData = [
                            'USERNAME' => $name,
                            'ID_CARD' => $idCard,
                            'TEL' => $tel,
                            'SEX' => $sexC,
                            'SOURCE' => $roomType,
                            'CREATE_TIME' => date('Y-m-d H:i:s'),
                        ];
                        //是否存在旧记录
                        $visitInfo = $this->visitorModel
                            ->where('ID_CARD', $idCard)
                            ->find();
                        if (!empty($visitInfo)) {
                            $rs1 = $this->visitorModel
                                ->where('ID_CARD', $idCard)
                                ->update($visitData);
                            if (!$rs1) {
                                throw new Exception('访客信息操作失败');
                            }
                            $visitId = $visitInfo['ID'];
                        } else {
                            $visitId = $this->visitorModel->insertGetId($visitData);
                        }
                        $checkIs = $this->checkinModel
                            ->where(['PERSON_ID' => $visitId])
                            ->value('ID');
                        if (!empty($checkIs)) {
                            continue;
                        }

                        $checkinData = [
                            'ROOM_ID' => $roomId,
                            'BED_ID' => $bedId,
                            'PERSON_ID' => $visitId,
                            'PERSON_TYPE' => 'TEMP_PERSON',
                            'CHECKIN_DATE' => format_time($checkinTime),
                            'ASSIGN_KEYS' => $key,
                            'RETURN_KEYS' => 0,
                            'STATE' => 'CHECKIN',
                            'ORG_ID' => '06',
                            'CREATE_TIME' => $time
                        ];
                    }
//                    var_dump($checkinData);
                    $checkin = $this->checkinModel->insert($checkinData);
                    if (!$checkin) {
                        throw new Exception();
                    }
                    $count++;
                }
//                Db::commit();
            } catch (Exception $e) {
                echo $currentRow.'行错误:'.$e->getMessage().PHP_EOL;
//                Db::rollback();
//                exit();
                continue;
            }
        }
        echo 'num:'.$count;exit();
    }

    /**
     * 更新床位属性
     * DateTime: 2024-04-28 13:33
     */
    public function upBed()
    {
        $index = Request::instance()->param('index', 0);
        $roomT = $this->configModel->getConf('06', 'ROOM_TYPE');
        $roomT = array_flip($roomT);
        $personT = $this->configModel->getConf('06', 'PERSON_TYPE');
        $personT = array_flip($personT);

        $filePath = 'C:\Users\kww\Desktop\项目文档\宿舍管理系统\V2\初始化需求数据-20240423.xlsx';
        $reader = new Xlsx();
        if (!$PHPExcel = $reader->load($filePath)) {
            app_exception('未知的文件格式');
        }
        $currentSheet = $PHPExcel->getSheet($index);  //读取文件中的第一个工作表
        $allRow = $currentSheet->getHighestRow(); //取得一共有多少行

        $time = date('Y-m-d H:i:s');
        $room = $house = '';
        for ($currentRow = 2; $currentRow <= $allRow; $currentRow++) {
            $houseC = trim($currentSheet->getCellByColumnAndRow(2, $currentRow)->getValue());
            $key = trim($currentSheet->getCellByColumnAndRow(3, $currentRow)->getValue());
            $roomC = trim($currentSheet->getCellByColumnAndRow(4, $currentRow)->getValue());
            $roomType = trim($currentSheet->getCellByColumnAndRow(5, $currentRow)->getValue());
            $bed = trim($currentSheet->getCellByColumnAndRow(7, $currentRow)->getValue());
            $bedType = trim($currentSheet->getCellByColumnAndRow(8, $currentRow)->getValue());
            $checkinTime = trim($currentSheet->getCellByColumnAndRow(9, $currentRow)->getValue());
            $personType = trim($currentSheet->getCellByColumnAndRow(10, $currentRow)->getValue());
            $emp = trim($currentSheet->getCellByColumnAndRow(11, $currentRow)->getValue());
            !empty($roomC) && $room = $roomC;
            !empty($houseC) && $house = $houseC;

            $roomId = $this->placeModel->where('NO', "$house-$room")->value('ID');
            $bedId = $this->placeModel->where('NO', "$house-$room-$bed")->value('ID');
            if (empty($roomId) || empty($bedId)) {
                continue;
            }

            $rs = $this->placeModel->where('ID',$bedId)->update([
                'LINK_TYPE' => $bedType == '下铺' ? 'DOWN' : 'UP',
            ]);

        }
        echo 'success';
    }

    /**
     * 更新房间类型
     * DateTime: 2024-07-28 16:03
     */
    public function upLinkType()
    {
        $index = Request::instance()->param('index', 1);

        $filePath = 'C:\Users\kww\Desktop\项目文档\宿舍管理系统\房间属性\行管房间属性.xlsx';
        $reader = new Xlsx();
        if (!$PHPExcel = $reader->load($filePath)) {
            app_exception('未知的文件格式');
        }
        $currentSheet = $PHPExcel->getSheet($index);  //读取文件中的第一个工作表
        $allRow = $currentSheet->getHighestRow(); //取得一共有多少行

        $room = $house = '';
        for ($currentRow = 1; $currentRow <= $allRow; $currentRow++) {
            $houseC = trim($currentSheet->getCellByColumnAndRow(3, $currentRow)->getValue());
            $roomC = trim($currentSheet->getCellByColumnAndRow(4, $currentRow)->getValue());
            $type = trim($currentSheet->getCellByColumnAndRow(5, $currentRow)->getValue());

            //A、B
//            !empty($houseC) && $house = substr($houseC, 0, 1);
//            !empty($roomC) && $room = substr($roomC, 1);
            //C
            !empty($roomC) && $room = $roomC;

            $key = "C-$room";
            $placeId = $this->placeModel->where('NO', $key)->where('LINK_TYPE',3)->value('ID');
            if (empty($placeId)) {
                continue;
            }
            if ($type == '主管级（含）以上') {
                $rs = $this->placeModel->where('ID', $placeId)->fetchSql(true)->update(['LINK_TYPE'=>15]);
                echo $rs.';'.PHP_EOL;
            }
        }
//        echo 'success';
        exit();
    }

    /**
     * 更新7月入住人员
     * DateTime: 2024-07-28 16:04
     */
    public function upEmpPre()
    {
        $index = Request::instance()->param('index', 0);

        $personT = $this->configModel->getConf('06', 'PERSON_TYPE');
        $personT = array_flip($personT);

        $filePath = 'C:\Users\kww\Desktop\项目文档\宿舍管理系统\数据初始化\初始化数据新0724.xlsx';
        $reader = new Xlsx();
        if (!$PHPExcel = $reader->load($filePath)) {
            app_exception('未知的文件格式');
        }
        $currentSheet = $PHPExcel->getSheet($index);  //读取文件中的第一个工作表
        $allRow = $currentSheet->getHighestRow(); //取得一共有多少行

        $time = date('Y-m-d H:i:s');
        $room = $house = '';
        for ($currentRow = 2; $currentRow <= $allRow; $currentRow++) {
            $houseC = trim($currentSheet->getCellByColumnAndRow(1, $currentRow)->getValue());
            $room = trim($currentSheet->getCellByColumnAndRow(2, $currentRow)->getValue());
            $bed = trim($currentSheet->getCellByColumnAndRow(3, $currentRow)->getValue());
            $emp = trim($currentSheet->getCellByColumnAndRow(4, $currentRow)->getValue());
            $checkinTime = trim($currentSheet->getCellByColumnAndRow(5, $currentRow)->getValue());
            $personType = 'BASE_PERSON';
            !empty($houseC) && $house = substr($houseC, 0, 1);
            !empty($checkinTime) && $checkinTime = format_time($checkinTime);

            $roomId = $this->placeModel->where('NO',"$house-$room")->value('ID');
            $bedId = $this->placeModel->where('NO',"$house-$room-$bed")->value('ID');
            if (empty($roomId) || empty($bedId)) {
                continue;
            }
            Db::startTrans();
            try {
                //房间入住信息
                $record = $this->checkinModel
                    ->where('ROOM_ID',$roomId)
                    ->where('BED_ID',$bedId)
                    ->whereIn('STATE', ['CHECKIN', 'WAIT_CHECKOUT'])
                    ->where('ORG_ID','06')
                    ->value('PERSON_ID');
                if (!empty($record) && $record != $emp) {
                    //房间入住信息有变动
                    $record = $this->checkinModel
                        ->where('ROOM_ID',$roomId)
                        ->where('BED_ID',$bedId)
                        ->whereIn('STATE', ['CHECKIN', 'WAIT_CHECKOUT'])
                        ->where('ORG_ID','06')
                        ->update(['STATE'=>'CHECKOUT','UPDATE_TIME'=>$time]);
                }
                //入住
                if (!empty($emp) && !empty($checkinTime)) {
                    $checkIs = $this->checkinModel
                        ->where(['PERSON_ID' => $emp])
                        ->order('ID','desc')
                        ->value('ID');

                    if (empty($checkIs)) {
                        $checkinData = [
                            'ROOM_ID' => $roomId,
                            'BED_ID' => $bedId,
                            'PERSON_ID' => $emp,
                            'PERSON_TYPE' => $personT[$personType] ?? 'BASE_PERSON',
                            'CHECKIN_DATE' => $checkinTime,
                            'ASSIGN_KEYS' => 0,
                            'RETURN_KEYS' => 0,
                            'STATE' => 'CHECKIN',
                            'ORG_ID' => '06',
                            'CREATE_TIME' => $time
                        ];
                        $checkin = $this->checkinModel->insert($checkinData);
                        if (!$checkin) {
                            throw new Exception();
                        }
                    }
                }
                //更新床位状态
                $this->placeModel
                    ->where('ID',$bedId)
                    ->update(['STATUS'=>!empty($emp) ? 'USED' : 'UNUSED']);

                Db::commit();
            } catch (Exception $e) {
                echo $currentRow.'行错误:'.$e->getMessage().PHP_EOL;
                Db::rollback();
//                exit();
                continue;
            }
        }
        echo 'success'; exit();
    }

    public function updateProp()
    {
        $list = $this->placePropModel->select();
        $data = [];
        $floorMap = [
            '1' => '一楼',
            '2' => '二楼',
            '3' => '三楼',
            '4' => '四楼',
            '5' => '五楼',
            '6' => '六楼',
            '7' => '七楼',
            '8' => '八楼',
            '9' => '九楼',
        ];
        foreach ($list as $datum) {
            $fileVal = json_decode($datum['FIELD_VALUE'], true);
            if (!empty($fileVal)) {
                $floor = substr($datum['FIELD_NAME'], 2, 1);

                $data[] = [
                    'ID' => $datum['ID'],
                    'FIELD_VALUE' => json_encode(array_merge($fileVal, ['FLOOR'=>$floorMap[$floor]]), JSON_UNESCAPED_UNICODE)
                ];
            }
        }
        if (!empty($data)) {
            $this->placePropModel->saveAll($data);
        }

        echo 'success';
        exit();

    }




}