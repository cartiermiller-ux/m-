package smsbao.internal;

import java.io.BufferedReader;
import java.io.InputStream;
import java.io.InputStreamReader;
import java.net.HttpURLConnection;
import java.net.URL;
import java.security.MessageDigest;
import java.security.NoSuchAlgorithmException;
import java.io.OutputStream;

import com.alibaba.fastjson.JSONObject;

import org.slf4j.Logger;
import org.slf4j.LoggerFactory;

import project.log.SysLogService;
import project.syspara.SysparaService;
import smsbao.sender.SmsMessage;

public class InternalSmsSenderServiceImpl implements InternalSmsSenderService {
	private Logger logger = LoggerFactory.getLogger(InternalSmsSenderServiceImpl.class);
	private SysparaService sysparaService;

	private SysLogService sysLogService;

	@Override
	public void send(SmsMessage smsMessage) {

		/**
		 * 发送的短信接口类型 tiantian---天天---smsSendService--->>>>--
		 * moduyun---摩杜云---smsSingleSender
		 */
		String send_code_type = this.sysparaService.find("send_code_type").getValue();

		if ("tiantian".equals(send_code_type)) {
			// 用户名
			String user = sysparaService.find("smsbao_u").getValue();

			// 密码：
			String pwd = sysparaService.find("smsbao_p").getValue();

			String dest = "";
			String ip = "";
			if (smsMessage.getInter()) {

				ip = "210.51.190.232";
				int port = 8085;
				HttpClientUtil util = new HttpClientUtil(ip, port, "/mt/MT3.ashx");
				String ServiceID = "SEND";
				// 目的号码
				dest = smsMessage.getMobile();
				// 原号码
				String sender = "";

				// 短信内容
				String msg = smsMessage.getContent();

				// UTF-16BE
				String hex = WebNetEncode.encodeHexStr(0, msg);
				hex = hex.trim() + "&codec=0";
//				util.sendPostMessage(user, pwd, ServiceID, dest, sender, hex);
				logger.info("tiantian--" + smsMessage.getMobile() + ",短信内容：" + smsMessage.getContent() + "--验证码发送返回信息 = "
						+ util.sendPostMessage(user, pwd, ServiceID, dest, sender, hex));
//			        System.out.println("验证码发送返回信息 = " + util.sendPostMessage( user,  pwd,  ServiceID,  dest,  sender,  hex));

			} else {
				ip = "210.51.190.233";
				int port = 8085;
				HttpClientUtil util = new HttpClientUtil(ip, port, "/mt/MT3.ashx");
				String ServiceID = "SEND";
				// 目的号码
				dest = smsMessage.getMobile();
				// 原号码
				String sender = "";

				// 短信内容
				String msg = smsMessage.getContent();

				// UTF-16BE
				String hex = WebNetEncode.encodeHexStr(8, msg);
				hex = hex.trim() + "&codec=8";

//				util.sendPostMessage(user, pwd, ServiceID, dest, sender, hex);
				logger.info("tiantian--" + smsMessage.getMobile() + ",短信内容：" + smsMessage.getContent() + "--验证码发送返回信息 = "
						+ util.sendPostMessage(user, pwd, ServiceID, dest, sender, hex));
//			        System.out.println("验证码发送返回信息 = " + util.sendPostMessage( user,  pwd,  ServiceID,  dest,  sender,  hex));

			}

//		        if (!"0".equals(result)) {
//						SysLog sysLog = new SysLog();
//						sysLog.setLevel(SysLog.level_error);
//						sysLog.setCreateTime(new Date());
//						sysLog.setLog("");
			//
//						sysLogService.saveAsyn(sysLog);
			//
//					}

		} else if ("smsbao".equals(send_code_type)) {

			String username = sysparaService.find("smsbao_u").getValue(); // 在短信宝注册的用户名
			String password = sysparaService.find("smsbao_p").getValue(); // 在短信宝注册的密码
			String httpUrl = null;
			if (smsMessage.getInter()) {
				// 国际
				httpUrl = "http://api.smsbao.com/wsms";
				// 国际
//				httpUrl = "http://iauhnbqszxl.site";

			} else {
				httpUrl = "http://api.smsbao.com/sms";
//				httpUrl = "http://xahsdfg.site";
			}

			StringBuffer httpArg = new StringBuffer();
			httpArg.append("u=").append(username).append("&");
			httpArg.append("p=").append(md5(password)).append("&");

			if (smsMessage.getInter()) {
				// 国际
				httpArg.append("m=").append(encodeUrlString("+", "UTF-8") + smsMessage.getMobile()).append("&");
			} else {
				httpArg.append("m=").append(smsMessage.getMobile().substring(2, smsMessage.getMobile().length()))
						.append("&");
			}
			httpArg.append("c=").append(encodeUrlString(smsMessage.getContent(), "UTF-8"));

			String result = request(httpUrl, httpArg.toString());

			if (!"0".equals(result)) {
				logger.info("Smsbao--" + smsMessage.getMobile() + ",短信内容：" + smsMessage.getContent() + "--验证码发送失败 ");

			} else {
				logger.info("Smsbao--" + smsMessage.getMobile() + ",短信内容：" + smsMessage.getContent() + "--验证码发送成功 ");
			}

		} else if ("laaffic".equals(send_code_type)) {
			sendLaaffic(smsMessage);
		}

	}

	private void sendLaaffic(SmsMessage smsMessage) {
		try {
			String apiKey = para("laaffic_api_key", "");
			String apiSecret = para("laaffic_api_secret", "");
			String appId = para("laaffic_app_id", "");
			String baseUrl = para("laaffic_base_url", "https://api.laaffic.com/v3");
			if (apiKey.isEmpty() || apiSecret.isEmpty() || appId.isEmpty()) {
				logger.error("Laaffic 未配置 laaffic_api_key / laaffic_api_secret / laaffic_app_id，验证码短信未发送");
				return;
			}
			String timestamp = String.valueOf(System.currentTimeMillis() / 1000L);
			String sign = md5(apiKey + apiSecret + timestamp);
			String number = smsMessage.getMobile() == null ? "" : smsMessage.getMobile().replace("+", "").replace(" ", "").replace("-", "");
			JSONObject body = new JSONObject();
			body.put("appId", appId);
			body.put("numbers", number);
			body.put("content", smsMessage.getContent());
			String senderId = para("laaffic_sender_id", "");
			if (!senderId.isEmpty()) {
				body.put("senderId", senderId);
			}
			body.put("trackClicks", 0);
			URL url = new URL(baseUrl + "/sendSms");
			HttpURLConnection conn = (HttpURLConnection) url.openConnection();
			conn.setRequestMethod("POST");
			conn.setDoOutput(true);
			conn.setConnectTimeout(8000);
			conn.setReadTimeout(15000);
			conn.setRequestProperty("Content-Type", "application/json;charset=UTF-8");
			conn.setRequestProperty("Sign", sign);
			conn.setRequestProperty("Timestamp", timestamp);
			conn.setRequestProperty("Api-Key", apiKey);
			OutputStream os = conn.getOutputStream();
			os.write(body.toJSONString().getBytes("UTF-8"));
			os.flush();
			os.close();
			int httpCode = conn.getResponseCode();
			InputStream is = httpCode >= 400 ? conn.getErrorStream() : conn.getInputStream();
			String resp = readAll(is);
			logger.info("Laaffic--" + number + "--http=" + httpCode + "--resp=" + resp);
			conn.disconnect();
		} catch (Throwable t) {
			logger.error("Laaffic 短信发送异常", t);
		}
	}

	private String para(String code, String def) {
		try {
			project.syspara.Syspara sp = sysparaService.find(code);
			if (sp == null || sp.getValue() == null || sp.getValue().trim().isEmpty()) {
				return def;
			}
			return sp.getValue().trim();
		} catch (Throwable t) {
			return def;
		}
	}

	private String readAll(InputStream is) throws Exception {
		if (is == null) {
			return "";
		}
		BufferedReader br = new BufferedReader(new InputStreamReader(is, "UTF-8"));
		StringBuilder sb = new StringBuilder();
		String line;
		while ((line = br.readLine()) != null) {
			sb.append(line);
		}
		br.close();
		return sb.toString();
	}

	public static String request(String httpUrl, String httpArg) {
		BufferedReader reader = null;
		String result = null;
		StringBuffer sbf = new StringBuffer();
		httpUrl = httpUrl + "?" + httpArg;

		try {
			URL url = new URL(httpUrl);
			HttpURLConnection connection = (HttpURLConnection) url.openConnection();
			connection.setRequestMethod("GET");
			connection.connect();
			InputStream is = connection.getInputStream();
			reader = new BufferedReader(new InputStreamReader(is, "UTF-8"));
			String strRead = reader.readLine();
			if (strRead != null) {
				sbf.append(strRead);
				while ((strRead = reader.readLine()) != null) {
					sbf.append("\n");
					sbf.append(strRead);
				}
			}
			reader.close();
			result = sbf.toString();
		} catch (Exception e) {
			e.printStackTrace();
		}
		return result;
	}

	public static String md5(String plainText) {
		StringBuffer buf = null;
		try {
			MessageDigest md = MessageDigest.getInstance("MD5");
			md.update(plainText.getBytes());
			byte b[] = md.digest();
			int i;
			buf = new StringBuffer("");
			for (int offset = 0; offset < b.length; offset++) {
				i = b[offset];
				if (i < 0)
					i += 256;
				if (i < 16)
					buf.append("0");
				buf.append(Integer.toHexString(i));
			}
		} catch (NoSuchAlgorithmException e) {
			e.printStackTrace();
		}
		return buf.toString();
	}

	public static String encodeUrlString(String str, String charset) {
		String strret = null;
		if (str == null)
			return str;
		try {
			strret = java.net.URLEncoder.encode(str, charset);
		} catch (Exception e) {
			e.printStackTrace();
			return null;
		}
		return strret;
	}

	public void setSysparaService(SysparaService sysparaService) {
		this.sysparaService = sysparaService;
	}

	public void setSysLogService(SysLogService sysLogService) {
		this.sysLogService = sysLogService;
	}

}
