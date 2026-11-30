//+------------------------------------------------------------------+
//| TradePilotExporter.mq5                                           |
//| Read-only exporter for TradePilot.                               |
//|                                                                  |
//| Sends balance, equity, open positions and deal history of the    |
//| logged-in account to TradePilot over HTTPS, plus closed OHLC     |
//| candles of the symbols/timeframes chosen in TradePilot (Market   |
//| Analysis page).                                                  |
//|                                                                  |
//| Safety:                                                          |
//|  - Contains no trading code: it never places, modifies or closes |
//|    orders or positions.                                          |
//|  - Never needs your MT5 password.                                |
//|  - The bridge token only lets this account push data and can be  |
//|    revoked in TradePilot. Note: EA inputs are saved unencrypted  |
//|    in the terminal profile; the Python bridge stores the token   |
//|    in Windows Credential Manager instead.                        |
//|                                                                  |
//| Setup: Tools > Options > Expert Advisors > "Allow WebRequest for |
//| listed URL" and add your TradePilot URL. Attach to any chart.    |
//+------------------------------------------------------------------+
#property copyright   "TradePilot"
#property version     "1.10"
#property description "Read-only: exports account, positions, deals and price candles to TradePilot. Never trades."

input string InpBaseUrl     = "https://app.example.com"; // TradePilot URL (https only)
input string InpToken       = "";                        // Bridge token (tp_...)
input int    InpSyncSeconds = 60;                        // Full sync interval (seconds)
input int    InpPollSeconds = 30;                        // Check for "Sync now" requests (seconds)
input int    InpHistoryDays = 365;                       // History on first sync (days)
input int    InpCandleCount = 300;                       // Closed candles per symbol/timeframe for analysis

#define BRIDGE_VERSION "1.1.0"
#define BATCH_SIZE     1000
#define MAX_SERIES     20

datetime g_lastSync = 0;
datetime g_lastCandles = 0;

//+------------------------------------------------------------------+
int OnInit()
  {
   if(StringFind(InpBaseUrl, "https://") != 0)
     {
      Alert("TradePilot: the URL must start with https://");
      return(INIT_PARAMETERS_INCORRECT);
     }
   if(StringFind(InpToken, "tp_") != 0)
     {
      Alert("TradePilot: paste the bridge token from TradePilot (starts with tp_).");
      return(INIT_PARAMETERS_INCORRECT);
     }
   EventSetTimer(MathMax(10, InpPollSeconds));
   Print("TradePilot exporter ", BRIDGE_VERSION, " started for account ", AccountInfoInteger(ACCOUNT_LOGIN), " (read-only).");
   return(INIT_SUCCEEDED);
  }

//+------------------------------------------------------------------+
void OnDeinit(const int reason)
  {
   EventKillTimer();
  }

//+------------------------------------------------------------------+
void OnTimer()
  {
   string status;
   int code = Http("GET", "/api/v1/sync/status", "", status);
   if(code != 200)
     {
      Print("TradePilot: status check failed (HTTP ", code, ").");
      return;
     }

   bool requested = StringFind(status, "\"sync_requested\":true") >= 0;
   if(requested || TimeLocal() - g_lastSync >= InpSyncSeconds)
     {
      if(SyncNow(status, requested))
         g_lastSync = TimeLocal();
     }

   SendCandles(status);
  }

//+------------------------------------------------------------------+
//| Closed candles for market analysis (symbols/timeframes come from |
//| the user's choice in TradePilot, returned by the status call).   |
//+------------------------------------------------------------------+
void SendCandles(const string status)
  {
   string symbols[];
   string tfs[];
   if(JsonArray(status, "symbols", symbols) == 0 || JsonArray(status, "timeframes", tfs) == 0)
      return;

   int interval = (int)StringToInteger(JsonNumber(status, "interval_seconds"));
   if(interval < 60)
      interval = 300;
   if(TimeLocal() - g_lastCandles < interval)
      return;

   int offset = UtcOffsetSeconds();
   int count = MathMax(50, MathMin(InpCandleCount, 1000));
   string series = "";
   int inBatch = 0;
   bool ok = true;

   for(int s = 0; s < ArraySize(symbols); s++)
     {
      string sym = symbols[s];
      if(!SymbolSelect(sym, true))
        {
         Print("TradePilot: symbol ", sym, " is not in this terminal; check the Market Watch name.");
         continue;
        }
      int digits = (int)SymbolInfoInteger(sym, SYMBOL_DIGITS);
      for(int t = 0; t < ArraySize(tfs); t++)
        {
         ENUM_TIMEFRAMES period = TimeframeFromName(tfs[t]);
         if(period == PERIOD_CURRENT)
            continue;
         MqlRates rates[];
         ArraySetAsSeries(rates, false);
         // Start at 1: skip the candle that is still forming.
         int got = CopyRates(sym, period, 1, count, rates);
         if(got <= 0)
           {
            Print("TradePilot: no ", sym, " ", tfs[t], " candles yet (error ", GetLastError(), ").");
            continue;
           }
         string candles = "";
         for(int i = 0; i < got; i++)
           {
            if(i > 0)
               candles += ",";
            candles += "{\"time\":" + IntegerToString((long)rates[i].time)
                       + ",\"open\":\"" + DoubleToString(rates[i].open, digits) + "\""
                       + ",\"high\":\"" + DoubleToString(rates[i].high, digits) + "\""
                       + ",\"low\":\"" + DoubleToString(rates[i].low, digits) + "\""
                       + ",\"close\":\"" + DoubleToString(rates[i].close, digits) + "\""
                       + ",\"tick_volume\":" + IntegerToString(rates[i].tick_volume) + "}";
           }
         if(series != "")
            series += ",";
         series += "{\"symbol\":\"" + Esc(sym) + "\",\"timeframe\":\"" + tfs[t] + "\",\"candles\":[" + candles + "]}";
         if(++inBatch == MAX_SERIES)
           {
            ok = PostCandles(series, offset) && ok;
            series = "";
            inBatch = 0;
           }
        }
     }
   if(series != "")
      ok = PostCandles(series, offset) && ok;
   if(ok)
      g_lastCandles = TimeLocal();
  }

//+------------------------------------------------------------------+
bool PostCandles(const string series, const int offset)
  {
   string body = "{\"bridge\":{\"type\":\"mql5_ea\",\"version\":\"" + BRIDGE_VERSION + "\"},"
                 + "\"utc_offset_seconds\":" + IntegerToString(offset) + ","
                 + "\"series\":[" + series + "]}";
   string response;
   int code = Http("POST", "/api/v1/market/candles", body, response);
   if(code != 200)
     {
      Print("TradePilot: sending candles failed (HTTP ", code, "): ", StringSubstr(response, 0, 300));
      return(false);
     }
   return(true);
  }

//+------------------------------------------------------------------+
ENUM_TIMEFRAMES TimeframeFromName(const string name)
  {
   if(name == "M5")  return PERIOD_M5;
   if(name == "M15") return PERIOD_M15;
   if(name == "M30") return PERIOD_M30;
   if(name == "H1")  return PERIOD_H1;
   if(name == "H4")  return PERIOD_H4;
   if(name == "D1")  return PERIOD_D1;
   if(name == "W1")  return PERIOD_W1;
   return PERIOD_CURRENT;
  }

//+------------------------------------------------------------------+
//| Broker server time minus UTC, rounded to 30 minutes.             |
//+------------------------------------------------------------------+
int UtcOffsetSeconds()
  {
   long diff = (long)(TimeTradeServer() - TimeGMT());
   return (int)(MathRound(diff / 1800.0) * 1800);
  }

//+------------------------------------------------------------------+
bool SyncNow(const string status, const bool manual)
  {
   int offset = UtcOffsetSeconds();
   datetime serverNow = TimeTradeServer();
   datetime from = serverNow - InpHistoryDays * 86400;

   // Resume from the last stored deal (UTC) with a 2-day overlap.
   string lastDeal = JsonString(status, "last_deal_at");
   if(lastDeal != "")
     {
      string t = StringSubstr(lastDeal, 0, 19);
      StringReplace(t, "-", ".");
      StringReplace(t, "T", " ");
      from = StringToTime(t) + offset - 2 * 86400;
     }

   if(!HistorySelect(from, serverNow + 86400))
     {
      ReportError("HistorySelect failed: " + IntegerToString(GetLastError()));
      return(false);
     }

   string account   = AccountJson(offset);
   string positions = PositionsJson();
   int total = HistoryDealsTotal();
   int start = 0;

   do
     {
      int end = MathMin(start + BATCH_SIZE, total);
      string deals = "";
      for(int i = start; i < end; i++)
        {
         ulong ticket = HistoryDealGetTicket(i);
         if(ticket == 0)
            continue;
         if(deals != "")
            deals += ",";
         deals += DealJson(ticket);
        }

      string body = "{\"trigger\":\"" + (manual ? "manual" : "auto") + "\","
                    + "\"bridge\":{\"type\":\"mql5_ea\",\"version\":\"" + BRIDGE_VERSION + "\"},"
                    + "\"account\":" + account + ","
                    + "\"deals\":[" + deals + "]";
      if(end >= total)
         body += ",\"positions\":[" + positions + "]";
      body += "}";

      string response;
      int code = Http("POST", "/api/v1/sync", body, response);
      if(code != 200)
        {
         Print("TradePilot: sync failed (HTTP ", code, "): ", StringSubstr(response, 0, 300));
         return(false);
        }
      start = end;
     }
   while(start < total);

   Print("TradePilot: synced ", total, " deals and ", PositionsTotal(), " open positions.");
   return(true);
  }

//+------------------------------------------------------------------+
string AccountJson(const int offset)
  {
   return "{\"login\":\"" + IntegerToString(AccountInfoInteger(ACCOUNT_LOGIN)) + "\","
          + "\"server\":\"" + Esc(AccountInfoString(ACCOUNT_SERVER)) + "\","
          + "\"currency\":\"" + Esc(AccountInfoString(ACCOUNT_CURRENCY)) + "\","
          + "\"balance\":\"" + DoubleToString(AccountInfoDouble(ACCOUNT_BALANCE), 2) + "\","
          + "\"equity\":\"" + DoubleToString(AccountInfoDouble(ACCOUNT_EQUITY), 2) + "\","
          + "\"leverage\":" + IntegerToString(AccountInfoInteger(ACCOUNT_LEVERAGE)) + ","
          + "\"utc_offset_seconds\":" + IntegerToString(offset) + "}";
  }

//+------------------------------------------------------------------+
string DealJson(const ulong ticket)
  {
   long   type  = HistoryDealGetInteger(ticket, DEAL_TYPE);
   long   entry = HistoryDealGetInteger(ticket, DEAL_ENTRY);
   double sl    = HistoryDealGetDouble(ticket, DEAL_SL);
   double tp    = HistoryDealGetDouble(ticket, DEAL_TP);

   string json = "{\"ticket\":\"" + IntegerToString((long)ticket) + "\","
                 + "\"order\":\"" + IntegerToString(HistoryDealGetInteger(ticket, DEAL_ORDER)) + "\","
                 + "\"position_id\":\"" + IntegerToString(HistoryDealGetInteger(ticket, DEAL_POSITION_ID)) + "\","
                 + "\"symbol\":\"" + Esc(HistoryDealGetString(ticket, DEAL_SYMBOL)) + "\","
                 + "\"type\":\"" + DealType(type) + "\","
                 + "\"entry\":\"" + DealEntry(entry) + "\","
                 + "\"volume\":\"" + DoubleToString(HistoryDealGetDouble(ticket, DEAL_VOLUME), 4) + "\","
                 + "\"price\":\"" + DoubleToString(HistoryDealGetDouble(ticket, DEAL_PRICE), 8) + "\","
                 + "\"profit\":\"" + DoubleToString(HistoryDealGetDouble(ticket, DEAL_PROFIT), 2) + "\","
                 + "\"commission\":\"" + DoubleToString(HistoryDealGetDouble(ticket, DEAL_COMMISSION), 2) + "\","
                 + "\"swap\":\"" + DoubleToString(HistoryDealGetDouble(ticket, DEAL_SWAP), 2) + "\","
                 + "\"fee\":\"" + DoubleToString(HistoryDealGetDouble(ticket, DEAL_FEE), 2) + "\","
                 + "\"magic\":\"" + IntegerToString(HistoryDealGetInteger(ticket, DEAL_MAGIC)) + "\","
                 + "\"comment\":\"" + Esc(HistoryDealGetString(ticket, DEAL_COMMENT)) + "\","
                 + "\"time\":" + IntegerToString(HistoryDealGetInteger(ticket, DEAL_TIME)) + ","
                 + "\"time_msc\":" + IntegerToString(HistoryDealGetInteger(ticket, DEAL_TIME_MSC));
   if(sl > 0)
      json += ",\"sl\":\"" + DoubleToString(sl, 8) + "\"";
   if(tp > 0)
      json += ",\"tp\":\"" + DoubleToString(tp, 8) + "\"";
   return json + "}";
  }

//+------------------------------------------------------------------+
string PositionsJson()
  {
   string json = "";
   for(int i = 0; i < PositionsTotal(); i++)
     {
      ulong ticket = PositionGetTicket(i);
      if(ticket == 0)
         continue;
      double sl = PositionGetDouble(POSITION_SL);
      double tp = PositionGetDouble(POSITION_TP);
      if(json != "")
         json += ",";
      json += "{\"ticket\":\"" + IntegerToString(PositionGetInteger(POSITION_IDENTIFIER)) + "\","
              + "\"symbol\":\"" + Esc(PositionGetString(POSITION_SYMBOL)) + "\","
              + "\"type\":\"" + (PositionGetInteger(POSITION_TYPE) == POSITION_TYPE_BUY ? "buy" : "sell") + "\","
              + "\"volume\":\"" + DoubleToString(PositionGetDouble(POSITION_VOLUME), 4) + "\","
              + "\"price_open\":\"" + DoubleToString(PositionGetDouble(POSITION_PRICE_OPEN), 8) + "\","
              + "\"sl\":" + (sl > 0 ? "\"" + DoubleToString(sl, 8) + "\"" : "null") + ","
              + "\"tp\":" + (tp > 0 ? "\"" + DoubleToString(tp, 8) + "\"" : "null") + ","
              + "\"time\":" + IntegerToString(PositionGetInteger(POSITION_TIME)) + "}";
     }
   return json;
  }

//+------------------------------------------------------------------+
string DealType(const long type)
  {
   switch((int)type)
     {
      case DEAL_TYPE_BUY:        return "buy";
      case DEAL_TYPE_SELL:       return "sell";
      case DEAL_TYPE_BALANCE:    return "balance";
      case DEAL_TYPE_CREDIT:     return "credit";
      case DEAL_TYPE_CHARGE:     return "charge";
      case DEAL_TYPE_CORRECTION: return "correction";
      case DEAL_TYPE_BONUS:      return "bonus";
      case DEAL_TYPE_COMMISSION:
      case DEAL_TYPE_COMMISSION_DAILY:
      case DEAL_TYPE_COMMISSION_MONTHLY:
      case DEAL_TYPE_COMMISSION_AGENT_DAILY:
      case DEAL_TYPE_COMMISSION_AGENT_MONTHLY:
         return "commission";
     }
   return "other";
  }

//+------------------------------------------------------------------+
string DealEntry(const long entry)
  {
   switch((int)entry)
     {
      case DEAL_ENTRY_IN:     return "in";
      case DEAL_ENTRY_OUT:    return "out";
      case DEAL_ENTRY_INOUT:  return "inout";
      case DEAL_ENTRY_OUT_BY: return "out_by";
     }
   return "none";
  }

//+------------------------------------------------------------------+
//| Minimal JSON helpers                                             |
//+------------------------------------------------------------------+
string Esc(string s)
  {
   StringReplace(s, "\\", "\\\\");
   StringReplace(s, "\"", "\\\"");
   StringReplace(s, "\r", " ");
   StringReplace(s, "\n", " ");
   StringReplace(s, "\t", " ");
   return s;
  }

string JsonString(const string json, const string key)
  {
   string needle = "\"" + key + "\":\"";
   int pos = StringFind(json, needle);
   if(pos < 0)
      return "";
   pos += StringLen(needle);
   int end = StringFind(json, "\"", pos);
   return end > pos ? StringSubstr(json, pos, end - pos) : "";
  }

//| Values of a flat JSON string array, e.g. "symbols":["A","B"].     |
int JsonArray(const string json, const string key, string &out[])
  {
   ArrayResize(out, 0);
   string needle = "\"" + key + "\":[";
   int pos = StringFind(json, needle);
   if(pos < 0)
      return 0;
   pos += StringLen(needle);
   int end = StringFind(json, "]", pos);
   if(end <= pos)
      return 0;
   string parts[];
   int n = StringSplit(StringSubstr(json, pos, end - pos), ',', parts);
   for(int i = 0; i < n; i++)
     {
      string v = parts[i];
      StringReplace(v, "\"", "");
      StringTrimLeft(v);
      StringTrimRight(v);
      if(v == "")
         continue;
      int size = ArraySize(out);
      ArrayResize(out, size + 1);
      out[size] = v;
     }
   return ArraySize(out);
  }

string JsonNumber(const string json, const string key)
  {
   string needle = "\"" + key + "\":";
   int pos = StringFind(json, needle);
   if(pos < 0)
      return "";
   pos += StringLen(needle);
   int end = pos;
   while(end < StringLen(json) && StringGetCharacter(json, end) >= '0' && StringGetCharacter(json, end) <= '9')
      end++;
   return StringSubstr(json, pos, end - pos);
  }

//+------------------------------------------------------------------+
int Http(const string method, const string path, const string body, string &response)
  {
   char data[];
   char result[];
   string resultHeaders;
   string headers = "Authorization: Bearer " + InpToken + "\r\n"
                    + "Accept: application/json\r\n"
                    + "Content-Type: application/json\r\n";

   if(body != "")
     {
      int n = StringToCharArray(body, data, 0, WHOLE_ARRAY, CP_UTF8);
      ArrayResize(data, MathMax(n - 1, 0)); // drop the terminating zero
     }

   string base = InpBaseUrl;
   if(StringSubstr(base, StringLen(base) - 1) == "/")
      base = StringSubstr(base, 0, StringLen(base) - 1);

   ResetLastError();
   int code = WebRequest(method, base + path, headers, 15000, data, result, resultHeaders);
   if(code == -1)
     {
      Print("TradePilot: WebRequest error ", GetLastError(), ". Add ", base, " under Tools > Options > Expert Advisors > Allow WebRequest.");
      return(-1);
     }
   response = CharArrayToString(result, 0, WHOLE_ARRAY, CP_UTF8);
   return(code);
  }

//+------------------------------------------------------------------+
void ReportError(const string message)
  {
   string response;
   Http("POST", "/api/v1/sync/error", "{\"message\":\"" + Esc(message) + "\"}", response);
  }
//+------------------------------------------------------------------+
