<?php 
namespace app\index\controller;
use think\Controller;
use think\Db;

class Getdata extends Controller{

	public function __construct(){
		parent::__construct();
		$this->minute = strtotime(date('Y-m-d H:i',time()));
		
		$this->now_time = time();
		$this->start_time = mktime(0,0,0,date('m'),date('d'),date('Y'));
		$this->today =  strtotime(date('Y-m-d',$this->now_time));
		
		
	}
	
	
	public function fudong($price,$pro)
	{
		$point_top = $pro['point_top'];
		
		$FloatLength = getFloatLength($point_top);
		$jishu_rand = pow(10,$FloatLength);

		// 2026-11-23: 放大行情波动幅度，让前台价格/K线肉眼可见地实时跳动
		// 基准幅度 = max(point_top, rands)，放大 10 倍；同时保证每次至少约 0.02% 的相对波动
		$base_amp = (float)$point_top;
		if (isset($pro['rands']) && (float)$pro['rands'] > $base_amp) {
			$base_amp = (float)$pro['rands'];
		}
		$amp = (int)round($base_amp * $jishu_rand * 10);
		$rel_amp = (int)round($price * 0.0002 * $jishu_rand);
		if ($rel_amp > $amp) {
			$amp = $rel_amp;
		}
		if ($amp < 1) {
			$amp = 1;
		}
		$rand = rand(-$amp, $amp) / $jishu_rand;
		
		$price = $price + $rand;
		
		// 均值回归：偏离开盘价超过 2% 时反向拉回，避免长期单边漂移
		$open = isset($pro['Open']) ? (float)$pro['Open'] : 0;
		if ($open > 0) {
			$dev = ($price - $open) / $open;
			$max_dev = 0.03;
			if ($dev > $max_dev) {
				$price = $open * (1 + $max_dev);
			} elseif ($dev < -$max_dev) {
				$price = $open * (1 - $max_dev);
			}
		}
		
		return $price;
	}

	
	
	public function get()
	{
		// 轻量模式：?light=1 时只更新价格（前台秒级行情），K线落库/订单结算仍由完整模式执行
		$light = (int)input('get.light', 0);
		//行情驱动每 2 秒被 quote-worker 调用一次（light），每 5 次调用执行一次完整模式：先开启输出缓冲，
		//否则循环内 echo 之后再写 cookie（订单结算时）会触发 headers already sent 告警并被框架抛异常，导致整轮行情中断
		ob_start();

		//产品列表
		$pro = db('productinfo')->where('isdelete',0)->select();
        $nowtime = time();//当前时间
		if(!isset($pro)) return false;
		foreach ($pro as $k => $v) 
		{

            $date = 0;

            //procode 可能带斜杠（例如历史遗留的 LTC/USDT），写 runtime 文件名前统一替换为下划线，避免 file_put_contents 目录不存在报错中断整轮行情
            $procode_file = str_replace(array('/','\\'), '_', $v['procode']);

           //平台币
			if(in_array($v['procode'],array("96","35","36","37"))) {
                $dir = "runtime/get";
                $this->mkdirs($dir, $mode = 0777);

                if (file_exists("runtime/get/data" . $procode_file . ".php")) {
                    $date = file_get_contents("runtime/get/data" . $procode_file . ".php");
                } else {
                    $date = 0;
                    file_put_contents("runtime/get/data" . $procode_file . ".php", $date);
                }

                if ($date == '' || $date <= '0') {
                    $id = db("min1msg")->where(array('type' => $v['procode']))->max('id');
                    $date = db("min1msg")->where(array('id' => $id))->value('close');
                }

                if ($date == '' || $date <= '0') {
                    $date = db('productdata')->where('pid',$v['pid'])->value('Price');
                }



            }else{
                //本地行情模式：外盘源（binance/sojex）已不可用，
                //改以库中最新价作为基准，再由 fudong() 叠加随机波动，保证盘口与K线连续变化
                $date = db('productdata')->where('pid',$v['pid'])->value('Price');
                if(empty($date)){
                    $date = db('min1msg')->where('type',$v['procode'])->order('id desc')->value('close');
                }

            }

            if(!isset($date) || empty($date) || $date<0) continue;

            if(file_exists("runtime/get/fengkong".$procode_file.".php"))
            {
                $fengkong= file_get_contents("runtime/get/fengkong".$procode_file.".php");
                if($fengkong==''){
                    $fengkong=0;
                }
            }else
            {

                $fengkong=0;
                file_put_contents("runtime/get/fengkong".$procode_file.".php",$fengkong);
            }

            $isopen = ChickIsOpen_k($v['pid']);
			if($isopen)
			{
				$date = $this->fudong($date,$v)+$fengkong;
			}else{
			    $date = $date+$fengkong;
			}


            

            echo $v['ptitle'].'：'.$date;
            echo "<br>";

            if(in_array($v['procode'],array("96","35","36","37","44","51","22","52","92","55"))) {
                file_put_contents("runtime/get/data".$procode_file.".php",$date);
            }


            if(file_exists("runtime/get/fengkong".$procode_file.".php"))
            {
                if($fengkong!=0)
                {
                    if(in_array($v['procode'],array("96","35","36","37","44","51","22","52","92","55"))) {
                        file_put_contents("runtime/get/fengkong".$procode_file.".php",0);
                    }
                }
            }




            // ===== 轻量模式：只把最新价写回 productdata（供前台秒级轮询），不写K线/不结算 =====
            if ($light) {
                $row_ld = db('productdata')->where('pid', $v['pid'])->find();
                $price_ld = rtrim(rtrim(number_format((float)$date, 10, '.', ''), '0'), '.');
                if ($price_ld === '' || $price_ld === '-') {
                    $price_ld = '0';
                }
                if (strpos($price_ld, '.') === false) {
                    $price_ld .= '.00';
                }
                $upd_ld = array('Price' => $price_ld, 'UpdateTime' => time());
                if (!empty($row_ld['Open']) && $row_ld['Open'] > 0) {
                    $upd_ld['DiffRate'] = round(($date - $row_ld['Open']) / $row_ld['Open'] * 100, 2);
                }
                db('productdata')->where('pid', $v['pid'])->update($upd_ld);
                continue;
            }

            $mintime = strtotime(date('Y-m-d H:i',$nowtime));
            $daytime = strtotime(date('Y-m-d',$nowtime));
            if($date){
                $data['type'] = $v['procode'];
                $data['price'] = $date;
                $data['createtime']= $nowtime;
                $data['mintime'] = $mintime;
                $data['daytime'] = $daytime;

                db('msg')->insert($data);


                $this->data($v['procode'],$date,$v['pid']);
            }

		}	

		//缓冲内容统一输出（保持原有调试回显的同时避免提前发送响应头）
		echo ob_get_clean();
	}
	
	
	public function mkdirs($dir, $mode = 0777) {
		if (is_dir($dir) || @mkdir($dir, $mode))
			return TRUE;
		if (!mkdirs(dirname($dir), $mode))
			return FALSE;
		return @mkdir($dir, $mode);
	}
	
	
	public function data($type,$close,$pids)
	{
		$cha = $this->now_time-$this->start_time;
		
		//1分钟K线
		$nearmin = floor($cha/60)*60+$this->start_time;
		$snearmin = $nearmin-60;
		if(db('min1msg')->where(array("mintime"=>$nearmin,"type"=>$type))->count()){
			//存在
			$id = db("min1msg")->where(array("mintime"=>$nearmin,"type"=>$type))->value('id');
			$thisdata['high']= db("msg")->where(array('mintime'=>$nearmin,'type'=>$type))->max('price');
			$thisdata['low'] = db("msg")->where(array('mintime'=>$nearmin,'type'=>$type))->min('price');
			$thisdata['close']= $close;
			db('min1msg')->where('id',$id)->update($thisdata);
			 
		}else{
			//不存在
			$adddata['type']=$type;
			$adddata['creattime']=time();
			$adddata['mintime']=$nearmin;
			$adddata['daytime']=$this->today;
			$adddata['high']= db("msg")->where(array('mintime'=>$nearmin,'type'=>$type))->max('price');
			$adddata['low'] = db("msg")->where(array('mintime'=>$nearmin,'type'=>$type))->min('price');
			//$openid = db("msg")->where(array('mintime'=>$nearmin,'type'=>$type))->min('id');
			
			if(db('min1msg')->where(array("mintime"=>$snearmin,"type"=>$type))->count()){
				$adddata['open']= db('min1msg')->where(array("mintime"=>$snearmin,"type"=>$type))->value('close');
				
			}else{
				
				$openid = db("msg")->where(array('mintime'=>$snearmin,'type'=>$type))->max('id');
				$adddata['open']= db("msg")->where(array('id'=>$openid))->value('price');
			}
			if(empty($adddata['open'])){
                $openid = db("msg")->where(array('type'=>$type))->max('id');
                $adddata['open']= db("msg")->where(array('id'=>$openid))->value('price');
            }
			
			
			$adddata['close']= $close;
			db('min1msg')->insert($adddata);
		}
		//删除秒表


        $delerow = db('msg')->field("id")->where("type = '".$type."'")->order("id desc")->limit(100)->select();

       $zuixiao =  min($delerow);
     	db('msg')->where("type = '".$type."' and id <'$zuixiao[id]'")->delete();
		
		
		
		//5分钟K线
		$nearmin = floor($cha/300)*300+$this->start_time;
		$snearmin = $nearmin-300;
		if(db('min5msg')->where(array("mintime"=>$nearmin,"type"=>$type))->count()){
			//存在
			$id = db("min5msg")->where(array("mintime"=>$nearmin,"type"=>$type))->value('id');
			$where = "mintime >= '".$nearmin."' and type = '".$type."'";
			$thisdata['high']= db("min1msg")->where($where)->max('high');
			$thisdata['low'] = db("min1msg")->where($where)->min('low');
			$thisdata['close']= $close;
			db('min5msg')->where('id',$id)->update($thisdata);
			 
		}else{
			//不存在
			$adddata['type']=$type;
			$adddata['creattime']=time();
			$adddata['mintime']=$nearmin;
			$adddata['daytime']=$this->today;	
			$where = "mintime >= '".$nearmin."' and type = '".$type."'";
			$adddata['high']= db("min1msg")->where($where)->max('high');
			$adddata['low'] = db("min1msg")->where($where)->min('low');
			if(db('min5msg')->where(array("mintime"=>$snearmin,"type"=>$type))->count()){
				$adddata['open']= db('min5msg')->where(array("mintime"=>$snearmin,"type"=>$type))->value('close');
				
			}else{
				$openid = db("min1msg")->where($where)->min('id');
				$adddata['open']= db("min1msg")->where(array('id'=>$openid))->value('open');	
			}
			
			
			$adddata['close']= $close;
			db('min5msg')->insert($adddata);
		}
		
		//删除分钟表

        $delerow = db('min1msg')->field("id")->where("type = '".$type."'")->order("id desc")->limit(150)->select();

        $zuixiao =  min($delerow);
        db('min1msg')->where("type = '".$type."' and id <'$zuixiao[id]'")->delete();
		
		
		//15分钟K线
		$nearmin = floor($cha/900)*900+$this->start_time;
		$snearmin = $nearmin-900;
		if(db('min15msg')->where(array("mintime"=>$nearmin,"type"=>$type))->count()){
			//存在
			$id = db("min15msg")->where(array("mintime"=>$nearmin,"type"=>$type))->value('id');
			$where = "mintime >= '".$nearmin."' and type = '".$type."'";
			$thisdata['high']= db("min5msg")->where($where)->max('high');
			$thisdata['low'] = db("min5msg")->where($where)->min('low');
			$thisdata['close']= $close;
			db('min15msg')->where('id',$id)->update($thisdata);
			 
		}else{
			//不存在
			$adddata['type']=$type;
			$adddata['creattime']=time();
			$adddata['mintime']=$nearmin;
			$adddata['daytime']=$this->today;	
			$where = "mintime >= '".$nearmin."' and type = '".$type."'";
			$adddata['high']= db("min5msg")->where($where)->max('high');
			$adddata['low'] = db("min5msg")->where($where)->min('low');
			
			if(db('min15msg')->where(array("mintime"=>$snearmin,"type"=>$type))->count()){
				$adddata['open']= db('min15msg')->where(array("mintime"=>$snearmin,"type"=>$type))->value('close');
				
			}else{
				
				$openid = db("min5msg")->where($where)->min('id');
				$adddata['open']= db("min5msg")->where(array('id'=>$openid))->value('open');
			}
			$adddata['close']= $close;
			db('min15msg')->insert($adddata);
		}
		


        $delerow = db('min5msg')->field("id")->where("type = '".$type."'")->order("id desc")->limit(150)->select();

        $zuixiao =  min($delerow);
        db('min5msg')->where("type = '".$type."' and id <'$zuixiao[id]'")->delete();
		
		//30分钟K线
		$nearmin = floor($cha/1800)*1800+$this->start_time;
		$snearmin = $nearmin-1800;
		if(db('min30msg')->where(array("mintime"=>$nearmin,"type"=>$type))->count()){
			//存在
			$id = db("min30msg")->where(array("mintime"=>$nearmin,"type"=>$type))->value('id');
			$where = "mintime >= '".$nearmin."' and type = '".$type."'";
			$thisdata['high']= db("min15msg")->where($where)->max('high');
			$thisdata['low'] = db("min15msg")->where($where)->min('low');
			$thisdata['close']= $close;
			db('min30msg')->where('id',$id)->update($thisdata);
			 
		}else{
			//不存在
			$adddata['type']=$type;
			$adddata['creattime']=time();
			$adddata['mintime']=$nearmin;
			$adddata['daytime']=$this->today;	
			$where = "mintime >= '".$nearmin."' and type = '".$type."'";
			$adddata['high']= db("min15msg")->where($where)->max('high');
			$adddata['low'] = db("min15msg")->where($where)->min('low');
			if(db('min30msg')->where(array("mintime"=>$snearmin,"type"=>$type))->count()){
				$adddata['open']= db('min30msg')->where(array("mintime"=>$snearmin,"type"=>$type))->value('close');
				
			}else{
				$openid = db("min15msg")->where($where)->min('id');
				$adddata['open']= db("min15msg")->where(array('id'=>$openid))->value('open');
			}
			$adddata['close']= $close;
			db('min30msg')->insert($adddata);
		}
		


        $delerow = db('min15msg')->field("id")->where("type = '".$type."'")->order("id desc")->limit(150)->select();

        $zuixiao =  min($delerow);
        db('min15msg')->where("type = '".$type."' and id <'$zuixiao[id]'")->delete();
		
		//60分钟K线
		$nearmin = floor($cha/3600)*3600+$this->start_time;
		$snearmin = $nearmin-3600;
		if(db('min60msg')->where(array("mintime"=>$nearmin,"type"=>$type))->count()){
			//存在
			$id = db("min60msg")->where(array("mintime"=>$nearmin,"type"=>$type))->value('id');
			$where = "mintime >= '".$nearmin."' and type = '".$type."'";
			$thisdata['high']= db("min30msg")->where($where)->max('high');
			$thisdata['low'] = db("min30msg")->where($where)->min('low');
			$thisdata['close']= $close;
			db('min60msg')->where('id',$id)->update($thisdata);
			 
		}else{
			//不存在
			$adddata['type']=$type;
			$adddata['creattime']=time();
			$adddata['mintime']=$nearmin;
			$adddata['daytime']=$this->today;	
			$where = "mintime >= '".$nearmin."' and type = '".$type."'";
			$adddata['high']= db("min30msg")->where($where)->max('high');
			$adddata['low'] = db("min30msg")->where($where)->min('low');
			if(db('min60msg')->where(array("mintime"=>$snearmin,"type"=>$type))->count()){
				$adddata['open']= db('min60msg')->where(array("mintime"=>$snearmin,"type"=>$type))->value('close');
				
			}else{
				$openid = db("min30msg")->where($where)->min('id');
				$adddata['open']= db("min30msg")->where(array('id'=>$openid))->value('open');
			}
			$adddata['close']= $close;
			db('min60msg')->insert($adddata);
		}


        $delerow = db('min30msg')->field("id")->where("type = '".$type."'")->order("id desc")->limit(150)->select();

        $zuixiao =  min($delerow);
        db('min30msg')->where("type = '".$type."' and id <'$zuixiao[id]'")->delete();
		
		
		//1天K线
		$nearmin = $this->start_time;
		$snearmin = $nearmin-86400;
		if(db('oneday')->where(array("mintime"=>$nearmin,"type"=>$type))->count()){
			//存在
			$id = db("oneday")->where(array("mintime"=>$nearmin,"type"=>$type))->value('id');
			$where = "mintime >= '".$nearmin."' and type = '".$type."'";
			$thisdata['high']= db("min60msg")->where($where)->max('high');
			$thisdata['low'] = db("min60msg")->where($where)->min('low');
			$thisdata['close']= $close;
			db('oneday')->where('id',$id)->update($thisdata);
			 
		}else{
			//不存在
			$adddata['type']=$type;
			$adddata['creattime']=time();
			$adddata['mintime']=$nearmin;
			$adddata['daytime']=$this->today;	
			$where = "mintime >= '".$nearmin."' and type = '".$type."'";
			$adddata['high']= db("min60msg")->where($where)->max('high');
			$adddata['low'] = db("min60msg")->where($where)->min('low');
			if(db('oneday')->where(array("mintime"=>$snearmin,"type"=>$type))->count()){
				$adddata['open']= db('oneday')->where(array("mintime"=>$snearmin,"type"=>$type))->value('close');
				
			}else{
				$openid = db("min60msg")->where($where)->min('id');
				$adddata['open']= db("min60msg")->where(array('id'=>$openid))->value('open');
			}
			$adddata['close']= $close;
			db('oneday')->insert($adddata);
		}
		



        $delerow = db('min60msg')->field("id")->where("type = '".$type."'")->order("id desc")->limit(150)->select();

        $zuixiao =  min($delerow);
        db('min60msg')->where("type = '".$type."' and id <'$zuixiao[id]'")->delete();

        $delerow = db('oneday')->field("id")->where("type = '".$type."'")->order("id desc")->limit(150)->select();

        $zuixiao =  min($delerow);
        db('oneday')->where("type = '".$type."' and id <'$zuixiao[id]'")->delete();

        $row = db('productdata')->where('pid',$pids)->find();
        //价格写库前统一格式化为普通小数：极小价格（如 SHIB/USD 0.0000125）若用 float 直接转字符串会变成 1.249E-5，
        //前台行情列表会原样显示科学计数法，这里格式化为十进制小数避免该问题
        $price_str = rtrim(rtrim(number_format((float)$close, 10, '.', ''), '0'), '.');
        if($price_str === '' || $price_str === '-'){
            $price_str = '0';
        }
        //整数值保留两位小数显示（例如 520 -> 520.00），与行情列表原有展示习惯一致
        if(strpos($price_str, '.') === false){
            $price_str .= '.00';
        }
        $upd = array('Price'=>$price_str,'UpdateTime'=>time());
        if(!empty($row['Open']) && $row['Open'] > 0){
            $upd['DiffRate'] = round(($close - $row['Open']) / $row['Open'] * 100, 2);
        }
        db('productdata')->where('pid',$pids)->update($upd);


        $this->timing_free_order($pids,$close);


	}



    public function timing_free_order($cpid,$price){

        $map = array(
            'ostaus'=>0,
            'is_timing'=>1,
            'pid'=> $cpid
        );
        $timing_order = db('order')->where($map)->select();

        foreach ($timing_order as $k => $v){



            if($v){
                $isopen = ChickIsOpen($v['pid']);
                if($isopen == 0){
                    continue;
                }

                $this->settlement_order($v['pid'],$v['oid'],$v['uid'],$v['buyprice'],$v['fee'],$v['onumber'],$v['ostyle'],2,$v['stop_win'],$v['stop_loss'],$price);
            }
        }
    }

    //产品id、订单id、用户id、入仓价、总费用、手数、方向、
    public function settlement_order($pid,$oid,$uid,$buyprice,$fee,$onumber,$ostyle,$type,$win=0,$loss=0,$prices){
        $price = array();
        $code = '';
        if(empty($prices)){
            $price = db('productdata')->field('Price')->where("pid=".$pid)->find();
        }else{
            $price['Price'] = $prices;
        }

        $code = db('productinfo')->field('code,decimal,numprice,procode')->where("pid=".$pid)->find();

        $ord=  db('order')->field('code,chicang,lang')->where("oid=".$oid)->find();
        $code['code'] =  $ord['code'];
        if($ord['lang']){
            cookie('think_var', $ord['lang']);
        }


        if($code['decimal']>=0){
            //平仓价
            $enter = sprintf("%.".$code['decimal']."f",$price['Price']);
            //入仓价
            $flat = sprintf("%.".$code['decimal']."f",$buyprice);
            //求小数精确数值
            //$point = ($enter*pow(10,$code['decimal']))-($flat*pow(10,$code['decimal']));
            $point = sprintf("%.".$code['decimal']."f",$enter - $flat);
        }else{
            //平仓价
            $enter_arr = explode('.',$price['Price']);
            $enter = substr($enter_arr[0],0,$code['decimal']);
            //入仓价
            $flat_arr = explode('.',$buyprice);
            $flat = substr($flat_arr[0],0,$code['decimal']);
            $point = $enter - $flat;
        }
        $umoney = db('userinfo')->where("uid=".$uid)->value('usermoney');







        // $this->textlog('6666',$price);
        //$range = $point*$code['code']*$ord['chicang'];
        $range = $point*$ord['chicang'];
        if($type == 1){
            $user_money = $fee;
            $d_map = array();
            if($ostyle == 0){
                //盈
                if($range>0){
                    $total_money = $range+$user_money;
                    $d_map['is_win'] = 1;
                    db('userinfo')->where('uid',$uid)->setInc('usermoney',$total_money);
                    $d_map['ploss'] = $range;
                }
                //平
                if($range == 0){
                    $total_money = $user_money;
                    if($total_money>0){
                        db('userinfo')->where('uid',$uid)->setInc('usermoney',$total_money);
                    }
                    $d_map['is_win'] = 3;
                    $d_map['ploss'] = 0;
                }
                //亏
                if($range<0){
                    $total_money = $user_money - abs($range);
                    if($total_money>0){
                        db('userinfo')->where('uid',$uid)->setInc('usermoney',$total_money);
                    }elseif($total_money<0){
                        db('userinfo')->where('uid',$uid)->setDec('usermoney',-1*$total_money);
                    }
                    $d_map['is_win'] = 2;
                    $d_map['ploss'] = $range;
                }
            }
            //买跌
            if($ostyle == 1){
                //盈
                if($range<0){
                    $total_money = abs($range)+$user_money;
                    $d_map['is_win'] = 1;
                    db('userinfo')->where('uid',$uid)->setInc('usermoney',$total_money);
                    $d_map['ploss'] = abs($range);
                }
                //平
                if($range==0){
                    $total_money = $user_money;
                    if($total_money>0){
                        db('userinfo')->where('uid',$uid)->setInc('usermoney',$total_money);
                    }
                    $d_map['is_win'] = 3;
                    $d_map['ploss'] = 0;
                }
                //亏
                if($range>0){
                    $total_money = $user_money - $range;
                    if($total_money>0){
                        db('userinfo')->where('uid',$uid)->setInc('usermoney',$total_money);
                    }elseif($total_money<0){
                        db('userinfo')->where('uid',$uid)->setDec('usermoney',-1*$total_money);
                    }
                    $d_map['is_win'] = 2;
                    $d_map['ploss'] = $range*(-1);
                }
            }
            $user_info = array();
            $user_info['oid'] = $oid;
            $user_info['uid'] = $uid;
            //平仓处理订单
            $d_map['ostaus'] = 1;
            $d_map['sellprice'] = $price['Price'];
            $d_map['oid'] = $oid;
            $d_map['selltime'] = time();
            $d_map['endloss'] = abs($range);
            db('order')->update($d_map);
            $total_money = sprintf("%.6f",$total_money);
            $this->set_order_log($user_info,$total_money,1);

            $fanorder = GetoneOrder($oid);
            $json['type'] = 'pingcang';
            $json['order'] = $fanorder;
           /* Gateway::sendToUid($uid,json_encode($json));*/

        }else{
            //系统平仓
            $total_fee = $fee;
            $d_map = array(
                'ostaus' => 1,
                'system' => 1,
                'selltime' => time()
            );

            //买涨
            if($ostyle == 0){

                //盈利
                if($range>0){
                    
                    
                    
                    if($win > 0){
				        $stop_win = ($total_fee+$umoney)*$win/100;
				    }else{
				        $stop_win = $total_fee+$umoney;
				    }

                    //止盈
                    if($range>=$stop_win){
                        $total_money = $total_fee+$stop_win;

                        $user_info = array();
                        $user_info['oid'] = $oid;
                        $user_info['uid'] = $uid;
                        if($total_money>0){
                            db('userinfo')->where('uid',$uid)->setInc('usermoney',$total_money);
                        }
                        //平仓处理订单
                        $d_map['sellprice'] = $price['Price'];
                        $d_map['ploss'] = $stop_win;
                        $d_map['oid'] = $oid;
                        $d_map['is_win'] = 1;
                        $d_map['endloss'] = abs($stop_win);
                        db('order')->update($d_map);
                        $total_money = sprintf("%.2f",$total_money);
                        $this->set_order_log($user_info,abs($total_money),2);

                        $fanorder = GetoneOrder($oid);
                        $json['type'] = 'pingcang';
                        $json['order'] = $fanorder;
                       /* Gateway::sendToUid($uid,json_encode($json));*/
                    }
                }
                //亏损
                if($range<0){
                    
                     if($loss>0 && $loss<100){
				        $stop_loss = ($total_fee+$umoney)*$loss/100;
				    }else{
				        $stop_loss = $total_fee+$umoney;
				    }

                    //止损
                    if(abs($range)>=$stop_loss){


                        $total_money = $total_fee-$stop_loss;

                        $user_info = array();
                        $user_info['oid'] = $oid;
                        $user_info['uid'] = $uid;
                        if($total_money>0){
                            db('userinfo')->where('uid',$uid)->setInc('usermoney',$total_money);
                        }elseif($total_money<0){
                            db('userinfo')->where('uid',$uid)->setDec('usermoney',-1*$total_money);
                        }
                        //平仓处理订单
                        $d_map['sellprice'] = $price['Price'];
                        $d_map['ploss'] = $stop_loss*(-1);
                        $d_map['oid'] = $oid;
                        $d_map['is_win'] = 2;
                        $d_map['endloss'] = abs($stop_loss);
                        db('order')->update($d_map);
                        $total_money = sprintf("%.2f",$total_money);
                        $this->set_order_log($user_info,$total_money,3);

                        $fanorder = GetoneOrder($oid);
                        $json['type'] = 'pingcang';
                        $json['order'] = $fanorder;
                       /* Gateway::sendToUid($uid,json_encode($json));*/
                    }
                }
            }
            //买跌
            if($ostyle == 1){
                //盈
                if($range<0){
                    
                   if($win > 0){
				        $stop_win = ($total_fee+$umoney)*$win/100;
				    }else{
				        $stop_win = $total_fee+$umoney;
				    }

                    if(abs($range)>=$stop_win){
                        $total_money = $total_fee+$stop_win;
                        $user_info = array();
                        $user_info['oid'] = $oid;
                        $user_info['uid'] = $uid;
                        if($total_money>0){
                            db('userinfo')->where('uid',$uid)->setInc('usermoney',$total_money);
                        }
                        //平仓处理订单
                        $d_map['sellprice'] = $price['Price'];
                        $d_map['ploss'] = $stop_win;
                        $d_map['oid'] = $oid;
                        $d_map['is_win'] = 1;
                        $d_map['endloss'] = abs($stop_win);
                        db('order')->update($d_map);
                        $total_money = sprintf("%.2f",$total_money);
                        $this->set_order_log($user_info,abs($total_money),2);

                        $fanorder = GetoneOrder($oid);
                        $json['type'] = 'pingcang';
                        $json['order'] = $fanorder;
                       /* Gateway::sendToUid($uid,json_encode($json));*/
                    }
                }
                //亏
                if($range>0){
                     if($loss>0 && $loss<100){
				        $stop_loss = ($total_fee+$umoney)*$loss/100;
				    }else{
				        $stop_loss = $total_fee+$umoney;
				    }

                    if(abs($range)>=$stop_loss){
                        $total_money = $total_fee-$stop_loss;
                        $user_info = array();
                        $user_info['oid'] = $oid;
                        $user_info['uid'] = $uid;
                        if($total_money>0){
                            db('userinfo')->where('uid',$uid)->setInc('usermoney',$total_money);
                        }elseif($total_money<0){
                            db('userinfo')->where('uid',$uid)->setDec('usermoney',-1*$total_money);
                        }
                        //平仓处理订单
                        $d_map['sellprice'] = $price['Price'];
                        $d_map['ploss'] = $stop_loss*(-1);
                        $d_map['oid'] = $oid;
                        $d_map['is_win'] = 2;
                        $d_map['endloss'] = abs($stop_loss);
                        db('order')->update($d_map);
                        $total_money = sprintf("%.2f",$total_money);
                        $this->set_order_log($user_info,$total_money,3);


                        $fanorder = GetoneOrder($oid);
                        $json['type'] = 'pingcang';
                        $json['order'] = $fanorder;
                       /* Gateway::sendToUid($uid,json_encode($json));*/
                    }
                }
            }
        }

    }

    public function textlog($file,$txt)
    {
        $fp =  fopen($file.'.txt','ab+');
        fwrite($fp,'-----------'.date('Y-m-d H:i:s').'-----------------');
        fwrite($fp,"\r\n\r\n\r\n");
        fwrite($fp,var_export($txt,true));
        fwrite($fp,"\r\n\r\n\r\n");
        fclose($fp);
    }






    public function jiadata()
    {


       /* $pro =  [ "3"=>"3","4"=>"4","5"=>"5","6"=>"6","12"=>"12","13"=>"13","14"=>"14","24"=>"24","25"=>"25","26"=>"26","28"=>"28","29"=>"29","30"=>"30","31"=>"31"];*/
        $pro =  [ "96"=>"96"];
        $datalen = ['1','2','3','4','5','6'];
        foreach ($pro as $key=>$val){
            foreach ($datalen as $value)
            {


                $geturl = 'https://m.sojex.net/api.do?rtp=CandleStick&type='.$value.'&qid='.$val;



                $html = $this->curlfun($geturl);



                $_arr = explode('[{',$html);
                if(!isset($_arr[1])){
                    return;
                }

                if(!empty($_arr[1])){
                    $array = explode('}]',$_arr[1]);
                }


                $_data_arr = explode('},{',$array[0]);


                $_count = count($_data_arr);
                //print_r($_count);exit;
                //$_data_arr = array_slice($_data_arr,$_count-150,$_count);


                foreach ($_data_arr as $k => $v)
                {


                    $_son_arr = explode(',', $v);
                    $_h_arr = explode(':',$_son_arr[1]);
                    $_l_arr = explode(':',$_son_arr[2]);
                    $_o_arr = explode(':',$_son_arr[0]);
                    $_c_arr = explode(':',$_son_arr[3]);
                    $_v_arr = explode(':',$_son_arr[5]);
                    $_t = explode(':',$_son_arr[6]);

                    $_h = substr($_h_arr[1],1,-1);
                    $_l = substr($_l_arr[1],1,-1);
                    $_o = substr($_o_arr[1],1,-1);
                    $_c = substr($_c_arr[1],1,-1);
                    $_v = substr($_v_arr[1],1,-1);




                    $_time = $_t[1]/1000;

                    $adddata = array();

                    $adddata['high'] = $_h;
                    $adddata['low'] = $_l;
                    $adddata['open'] = $_o;
                    $adddata['close'] = $_c ;
                    $adddata['type']=$key;
                    $adddata['creattime']=$_time;
                    $adddata['mintime']=$_time;

                    $adddata['daytime']=strtotime(date('Y-m-d',$_time));



                    if($value == '1') $table ="min1msg";
                    if($value == '2') $table ="min5msg";
                    if($value == '3') $table ="min15msg";
                    if($value == '4') $table ="min30msg";
                    if($value == '5') $table ="min60msg";
                    if($value == '6') $table ="oneday";


                    db($table)->insert($adddata);


                }
            }

        }
        echo 1;
    }


    public function jiadata_huobi()
    {
        exit;

        $pro =  [
            "eos"=>"eosusdt",
            "btc"=>"btcusdt",
            "ltc"=>"ltcusdt",
            "eth"=>"ethusdt",
            "xrp"=>"xrpusdt",
            "etc"=>"etcusdt",
            "doge"=>"dogeusdt",

        ];
        $datalen = ['1min','5min','15min','30min','60min','1day'];
        foreach ($pro as $key=>$val){
            foreach ($datalen as $value)
            {




                $geturl = "https://api.huobi.pro/market/history/kline?period=".$value."&size=100&symbol=".$val;

                $html = $this->curlfun($geturl);
                $html = json_decode($html,true);


                $_data_arr = $html['data'];
                $_data_arr =array_reverse($_data_arr);


                foreach ($_data_arr as $k => $v)
                {




                    $_h = $v['high'];
                    $_l = $v['low'];
                    $_o = $v['open'];
                    $_c = $v['close'];





                    $_time = $v['id'];

                    $adddata = array();

                    $adddata['high'] = $_h;
                    $adddata['low'] = $_l;
                    $adddata['open'] = $_o;
                    $adddata['close'] = $_c ;
                    $adddata['type']=$key;
                    $adddata['creattime']=$_time;
                    $adddata['mintime']=$_time;

                    $adddata['daytime']=strtotime(date('Y-m-d',$_time));



                    if($value == '1min') $table ="min1msg";
                    if($value == '5min') $table ="min5msg";
                    if($value == '15min') $table ="min15msg";
                    if($value == '30min') $table ="min30msg";
                    if($value == '60min') $table ="min60msg";
                    if($value == '1day') $table ="oneday";


                    db($table)->insert($adddata);


                }
            }

        }
        echo 1;
    }

    public function shanchu(){
        exit;
        db('msg')->where("type not in(35,36,37)")->delete();
        db('min1msg')->where("type not  in(35,36,37 )")->delete();
        db('min5msg')->where("type not in(35,36,37 )")->delete();
        db('min15msg')->where("type not  in(35,36,37 )")->delete();
        db('min30msg')->where("type not  in(35,36,37 )")->delete();
        db('min60msg')->where("type not  in(35,36,37 )")->delete();
        db('oneday')->where("type not  in(35,36,37 )")->delete();

        echo 1;exit;
    }
    
    
    
    /**
	 * 写入平仓日志
	 * @author lukui  2017-07-01
	 * @param  [type] $v        [description]
	 * @param  [type] $addprice [description]
	 */
	public function set_order_log($v,$addprice,$type=0)
	{
		$o_log['uid'] = $v['uid'];
		$o_log['oid'] = $v['oid'];
		$o_log['addprice'] = $addprice;
		$o_log['addpoint'] = 0;
		$o_log['time'] = time();
		$o_log['user_money'] = db('userinfo')->where('uid',$v['uid'])->value('usermoney');
		db('order_log')->insert($o_log);

		//资金日志
		if($type == 4){
			$des = \think\Lang::get('ai_lcf');
		}elseif($type == 5){
			$des = \think\Lang::get('ai_tjj');
		}
		else{
			$des = \think\Lang::get('jzd_pc');
		}



		if($type == 1){
			$info = \think\Lang::get('ai_lhyjypcjs');
		}elseif($type == 2){
			$info = \think\Lang::get('ai_hyjyztpcjs');
		}elseif($type == 3){
			$info = \think\Lang::get('ai_hyjyzspcjs');
		}elseif($type == 4){
			$info = \think\Lang::get('ai_ddlcf');
		}elseif($type == 5){
			$info = \think\Lang::get('ai_tjj');
		}
		else{
			$info = \think\Lang::get('ai_mhyjs');
		}

		if($addprice>=0){
			$leixing = 1;
			$money = $addprice;
		}else{
			$leixing = 2;
			$money = abs($addprice);
		}

		set_price_log($v['uid'],$leixing,$money,$des,$info,$v['oid'],$o_log['user_money']);
	}



    //curl获取数据
    public function curlfun($url, $params = array(), $method = 'GET')
    {
        $header = array();
        $opts = array(CURLOPT_TIMEOUT => 10, CURLOPT_RETURNTRANSFER => 1, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => false, CURLOPT_HTTPHEADER => $header);

        /* 根据请求类型设置特定参数 */
        switch (strtoupper($method)) {
            case 'GET' :
                $opts[CURLOPT_URL] = $url . '?' . http_build_query($params);
                $opts[CURLOPT_URL] = substr($opts[CURLOPT_URL],0,-1);
                break;
            case 'POST' :
                //判断是否传输文件
                $params = http_build_query($params);
                $opts[CURLOPT_URL] = $url;
                $opts[CURLOPT_POST] = 1;
                $opts[CURLOPT_POSTFIELDS] = $params;
                break;
            default :

        }
        /* 初始化并执行curl请求 */
        $ch = curl_init();
        curl_setopt_array($ch, $opts);
        $data = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if($error){
            $data = null;
        }
        return $data;
    }

}


 ?>