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

        $filePath = 'C:\Users\kww\Desktop\项目文档\宿舍管理系统\实施\E栋.xlsx';
        $reader = new Xlsx();
        if (!$PHPExcel = $reader->load($filePath)) {
            app_exception('未知的文件格式');
        }
        $currentSheet = $PHPExcel->getSheet(0);  //读取文件中的第一个工作表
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

            if (empty($room)) continue;
//            var_dump($idCard);
//            $bedType = trim($currentSheet->getCellByColumnAndRow(8, $currentRow)->getValue());
//            $personType = trim($currentSheet->getCellByColumnAndRow(10, $currentRow)->getValue());

            !empty($houseC) && $house = substr($houseC, 0, 1);
            !empty($checkinTime) && $checkinTime = format_time($checkinTime);

            $roomId = $this->placeModel->where('NO',"$house-$room")->value('ID');
//            $bedId = $this->placeModel->where('NO',"$house-$room-$bed")->value('ID');
//            if (empty($roomId) || empty($bedId)) {
//                continue;
//            }

            Db::startTrans();
            try {
                !empty($keyEnd) && $keyEndArr["$house-$room"] = (int)$keyEnd;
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
                }
                if (!empty($bed)) {
                    //床位
                    if ($name === "0") {
                        $lt = 'MISC';
                    } elseif (strpos($roomType,'夫妻') !== false) {
                        $lt = 'MULTI';
                    } else {
                        $lt = $up ? 'UP' : 'DOWN';
                        $up = !$up;
                    }
                    $bedData = [
                        'NO' => "$house-$room-$bed",
                        'NAME' => '床位'.$bed,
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
                    //入住
                    if (!empty($checkinTime)) {
                        if (!empty($emp)) {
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

                        $checkin = $this->checkinModel->insert($checkinData);
                        if (!$checkin) {
                            throw new Exception();
                        }
                    }
                }

                Db::commit();
                //使用钥匙数累加
                $keyArr["$house-$room"] += $key;

//                var_dump($keyEndArr,$keyArr);exit();
            } catch (Exception $e) {
                echo $currentRow.'行错误:'.$e->getMessage().PHP_EOL;
                Db::rollback();
                exit();
//                continue;
            }
        }

        //房间钥匙更新
        foreach ($keyEndArr as $no => $it1) {
            //查询
            $keys = $keyArr[$no] ?? 0;
            $keyNum = $it1 + $keys;
            if ($keyNum > 0) {
                $value = $this->placePropModel->where('FIELD_NAME', $no)->value('FIELD_VALUE');
                if (empty($value)) continue;
                $val = json_decode($value, true);
                $propD = array_merge(['KEYS_NUM'=>$keyNum], $val);
                $this->placePropModel->where('FIELD_NAME', $no)->update(['FIELD_VALUE'=>json_encode($propD)]);
            }
        }

        echo 'success';exit;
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
//                ->where('b.A_ID', 417)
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
     * 更新6月房间电费
     * DateTime: 2024-07-28 16:05
     */
    public function upElePre()
    {
        $index = Request::instance()->param('index', 1);

        $filePath = 'C:\Users\kww\Desktop\项目文档\宿舍管理系统\实施\房间初始化电量.xlsx';
        $reader = new Xlsx();
        if (!$PHPExcel = $reader->load($filePath)) {
            app_exception('未知的文件格式');
        }
        $currentSheet = $PHPExcel->getSheet($index);  //读取文件中的第一个工作表
        $allRow = $currentSheet->getHighestRow(); //取得一共有多少行

        $eleService = new ElectricService();
        $room = $house = '';
        for ($currentRow = 140; $currentRow <= $allRow; $currentRow++) {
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

            $eleService->eleHandle($roomInfo->toArray(), $number);
        }
        echo 'success';
    }

    /**
     * 更新5、6、7月入住电费记录
     * DateTime: 2024-07-28 16:05
     */
    public function upEmpElePre()
    {
        $index = Request::instance()->param('index', 2);

        $filePath = 'C:\Users\kww\Desktop\项目文档\宿舍管理系统\实施\个人电费记录.xlsx';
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
     * 初始化临时人员
     * DateTime: 2024-04-28 13:32
     */
    public function initTemp()
    {
        $roomT = $this->configModel->getConf('06', 'ROOM_TYPE');
        $roomT = array_flip($roomT);
        $personT = $this->configModel->getConf('06', 'PERSON_TYPE');
        $personT = array_flip($personT);

        $filePath = 'C:\Users\kww\Desktop\项目文档\宿舍管理系统\V1\初始化需求数据-20240409(2).xlsx';
        $reader = new Xlsx();
        if (!$PHPExcel = $reader->load($filePath)) {
            app_exception('未知的文件格式');
        }
        $currentSheet = $PHPExcel->getSheet(4);  //读取文件中的第一个工作表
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
            $source = trim($currentSheet->getCellByColumnAndRow(10, $currentRow)->getValue());
            $username = trim($currentSheet->getCellByColumnAndRow(11, $currentRow)->getValue());
            $idCard = trim($currentSheet->getCellByColumnAndRow(12, $currentRow)->getValue());
            $sex = trim($currentSheet->getCellByColumnAndRow(13, $currentRow)->getValue());
            $tel = trim($currentSheet->getCellByColumnAndRow(14, $currentRow)->getValue());
            !empty($roomC) && $room = $roomC;
            !empty($houseC) && $house = $houseC;

            $roomId = $this->placeModel->where('NO',"$house-$room")->value('ID');

            Db::startTrans();
            try {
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
                        'FIELD_VALUE' => json_encode(['KEYS_NUM'=>(int)$key]),
                    ];
                    $keyId = $this->placePropModel->insert($propData);
                    if (!$keyId) {
                        throw new Exception();
                    }
                }
                if (!empty($bed)) {
                    //床位
                    $roomIs = $this->placeModel->where('NO',"$house-$room-$bed")->find();
                    if (empty($roomIs)) {
                        $bedData = [
                            'NO' => "$house-$room-$bed",
                            'NAME' => '床位'.$bed,
                            'SEQ' => (int)$bed,
                            'ORG_ID' => '06',
                            'TYPE' => 'BED',
                            'LINK_TYPE' => $bedType == '下铺' ? 'DOWN' : 'UP',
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
                        $bedId = $roomIs->save(['STATUS'=>'USED']);
                        if ($bedId === false) {
                            throw new Exception();
                        }
                    }

                    //入住
                    if (!empty($idCard) && !empty($checkinTime)) {
                        //写入访客信息
                        $visitData = [
                            'USERNAME' => $username,
                            'ID_CARD' => $idCard,
                            'TEL' => $tel,
                            'SEX' => $sex,
                            'SOURCE' => $source,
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

                Db::commit();
            } catch (Exception $e) {
                echo $currentRow.'行错误:'.$e->getMessage().PHP_EOL;
                Db::rollback();
//                exit();
                continue;
            }
        }
        echo 'success';
    }


    /**
     * 更新临时人员
     * DateTime: 2024-04-28 13:32
     */
    public function upTemp()
    {
        $roomT = $this->configModel->getConf('06', 'ROOM_TYPE');
        $roomT = array_flip($roomT);

        $filePath = 'C:\Users\kww\Desktop\项目文档\宿舍管理系统\V2\初始化需求数据-20240423.xlsx';
        $reader = new Xlsx();
        if (!$PHPExcel = $reader->load($filePath)) {
            app_exception('未知的文件格式');
        }
        $currentSheet = $PHPExcel->getSheet(4);  //读取文件中的第一个工作表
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
            $source = trim($currentSheet->getCellByColumnAndRow(10, $currentRow)->getValue());
            $username = trim($currentSheet->getCellByColumnAndRow(11, $currentRow)->getValue());
            $idCard = trim($currentSheet->getCellByColumnAndRow(12, $currentRow)->getValue());
            $sex = trim($currentSheet->getCellByColumnAndRow(13, $currentRow)->getValue());
            $tel = trim($currentSheet->getCellByColumnAndRow(14, $currentRow)->getValue());
            !empty($roomC) && $room = $roomC;
            !empty($houseC) && $house = $houseC;

            $roomId = $this->placeModel->where('NO',"$house-$room")->value('ID');

            Db::startTrans();
            try {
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
                        'FIELD_VALUE' => json_encode(['KEYS_NUM'=>(int)$key]),
                    ];
                    $keyId = $this->placePropModel->insert($propData);
                    if (!$keyId) {
                        throw new Exception();
                    }
                }
                if (!empty($bed)) {
                    //床位
                    $bedIs = $this->placeModel->where('NO',"$house-$room-$bed")->find();
                    if (empty($bedIs)) {
                        $bedData = [
                            'NO' => "$house-$room-$bed",
                            'NAME' => '床位'.$bed,
                            'SEQ' => (int)$bed,
                            'ORG_ID' => '06',
                            'TYPE' => 'BED',
                            'LINK_TYPE' => $bedType == '下铺' ? 'DOWN' : 'UP',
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
                        $bedId = $bedIs->save(['STATUS'=>'USED']);
                        if ($bedId === false) {
                            throw new Exception();
                        }
                    }

                    //入住
                    if (!empty($idCard) && !empty($checkinTime)) {
                        //写入访客信息
                        $visitData = [
                            'USERNAME' => $username,
                            'ID_CARD' => $idCard,
                            'TEL' => $tel,
                            'SEX' => $sex,
                            'SOURCE' => $source,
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

                        //查询入住记录
                        $checkIs = $this->checkinModel
                            ->where('PERSON_ID', $visitId)
                            ->where('PERSON_TYPE','TEMP_PERSON')
                            ->value('ID');
                        if (empty($checkIs)) {
                            //没有记录
                            $checkinData = [
                                'ROOM_ID' => $roomId,
                                'BED_ID' => $bedId,
                                'PERSON_ID' => $visitId,
                                'PERSON_TYPE' => 'TEMP_PERSON',
                                'CHECKIN_DATE' => format_time($checkinTime),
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
//                        } else {
//                            if ($checkIs['BED_ID'] != $bedId) {
//                                //有记录房间不同
//                            }
                        }

                    }
                }

                Db::commit();
            } catch (Exception $e) {
                echo $currentRow.'行错误:'.$e->getMessage().PHP_EOL;
                Db::rollback();
//                exit();
                continue;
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

            if (empty($room)) continue;
            !empty($houseC) && $house = substr($houseC, 0, 1);
            !empty($checkinTime) && $checkinTime = format_time($checkinTime);

            $roomId = $this->placeModel->where('NO',"$house-$room")->value('ID');
            $bedId = $this->placeModel->where('NO',"$house-$room-$bed")->value('ID');
            if (empty($roomId) || empty($bedId)) {
                continue;
            }
            Db::startTrans();
            try {
                //入住
                if (!empty($checkinTime)) {
                    if (!empty($emp)) {
                        $checkIs = $this->checkinModel
                            ->where(['PERSON_ID' => $emp,'PERSON_TYPE' => 'BASE_PERSON'])
                            ->value('ID');
                        if (!$checkIs) {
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

                    $checkin = $this->checkinModel->insert($checkinData);
                    if (!$checkin) {
                        throw new Exception();
                    }
                }

                Db::commit();
            } catch (Exception $e) {
                echo $currentRow.'行错误:'.$e->getMessage().PHP_EOL;
                Db::rollback();
//                exit();
                continue;
            }
        }
        echo 'success';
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

        $filePath = 'C:\Users\kww\Desktop\项目文档\宿舍管理系统\实施\初始化数据新0724.xlsx';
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
                    ->where('STATE','CHECKIN')
                    ->where('ORG_ID','06')
                    ->value('PERSON_ID');
                if (!empty($record) && $record != $emp) {
                    //房间入住信息有变动
                    $record = $this->checkinModel
                        ->where('ROOM_ID',$roomId)
                        ->where('BED_ID',$bedId)
                        ->where('STATE','CHECKIN')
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






}