//+------------------------------------------------------------------+
//|                                        TrendRetestSignals.mq5    |
//|  Trend + structure buy/sell signal indicator for MetaTrader 5.   |
//|                                                                  |
//|  Rules (identical to backtest/strategy.py):                      |
//|   1. Trend : EMA(fast) vs EMA(slow), close on the same side of   |
//|              EMA(slow).                                          |
//|   2. ADX  >= InpAdxMin (skip sideways / choppy market).          |
//|   3a. Pullback : price dipped to EMA(pullback) in the last N     |
//|       bars, signal candle closes back beyond it, RSI back over   |
//|       50 (buy) / under 50 (sell).                                |
//|   3b. Breakout-Retest : close broke the last confirmed swing     |
//|       high/low, then price came back to that level and the       |
//|       signal candle rejected it.                                 |
//|   4. SL = InpSlAtr x ATR, TP = InpTpAtr x ATR from the close.    |
//|                                                                  |
//|  Signals appear ONLY on closed candles and never repaint.        |
//|  This indicator does NOT place trades. It is an analysis tool.   |
//|  Past results never guarantee future results.                    |
//+------------------------------------------------------------------+
#property copyright "TradePilot"
#property version   "1.00"
#property description "Trend + Breakout-Retest buy/sell signals with ATR stop-loss and take-profit."
#property description "Signals are on closed candles only (no repaint). Not financial advice."
#property indicator_chart_window
#property indicator_buffers 9
#property indicator_plots   7

#property indicator_label1  "Buy"
#property indicator_type1   DRAW_ARROW
#property indicator_color1  clrLimeGreen
#property indicator_width1  3
#property indicator_label2  "Sell"
#property indicator_type2   DRAW_ARROW
#property indicator_color2  clrRed
#property indicator_width2  3
#property indicator_label3  "Stop Loss"
#property indicator_type3   DRAW_ARROW
#property indicator_color3  clrOrangeRed
#property indicator_width3  1
#property indicator_label4  "Take Profit"
#property indicator_type4   DRAW_ARROW
#property indicator_color4  clrDodgerBlue
#property indicator_width4  1
#property indicator_label5  "EMA Fast"
#property indicator_type5   DRAW_LINE
#property indicator_color5  clrGold
#property indicator_width5  1
#property indicator_label6  "EMA Slow"
#property indicator_type6   DRAW_LINE
#property indicator_color6  clrMediumPurple
#property indicator_width6  2
#property indicator_label7  "EMA Pullback"
#property indicator_type7   DRAW_LINE
#property indicator_color7  clrSilver
#property indicator_style7  STYLE_DOT

//--- inputs
input group "Trend"
input int    InpEmaFast      = 50;    // EMA fast (trend)
input int    InpEmaSlow      = 200;   // EMA slow (trend)
input int    InpEmaPullback  = 20;    // EMA pullback zone
input int    InpAdxPeriod    = 14;    // ADX period
input double InpAdxMin       = 20.0;  // Minimum ADX (trend strength)
input group "Setups"
input bool   InpUsePullback  = false; // Use EMA Pullback setup (off: lost money in tests)
input bool   InpUseRetest    = true;  // Use Breakout-Retest setup
input int    InpRsiPeriod    = 14;    // RSI period
input int    InpPbLookback   = 3;     // Pullback lookback (bars)
input int    InpPivotLen     = 5;     // Swing pivot strength (bars each side)
input int    InpRetestBars   = 12;    // Max bars from breakout to retest
input double InpRetestTolAtr = 0.25;  // Retest tolerance (x ATR)
input double InpMinBodyAtr   = 0.2;   // Minimum signal candle body (x ATR)
input int    InpCooldown     = 3;     // Bars to wait after a signal
input group "Risk"
input int    InpAtrPeriod    = 14;    // ATR period
input double InpSlAtr        = 1.5;   // Stop loss (x ATR)
input double InpTpAtr        = 1.5;   // Take profit (x ATR)
input group "Display & Alerts"
input bool   InpShowEmas     = true;  // Show EMA lines
input bool   InpShowLevels   = true;  // Show SL/TP marks
input bool   InpShowPanel    = true;  // Show last-signal panel
input bool   InpAlertPopup   = true;  // Popup alert on new signal
input bool   InpAlertSound   = false; // Sound alert
input bool   InpAlertPush    = false; // Push notification to phone (MT5 app)
input bool   InpAlertEmail   = false; // Email alert
input int    InpMaxBars      = 5000;  // Bars to calculate (0 = all)

//--- buffers
double BufBuy[], BufSell[], BufSL[], BufTP[], BufEmaF[], BufEmaS[], BufEmaP[];
double BufAtr[], BufState[];

int hEmaF = INVALID_HANDLE, hEmaS = INVALID_HANDLE, hEmaP = INVALID_HANDLE;
int hRsi = INVALID_HANDLE, hAtr = INVALID_HANDLE, hAdx = INVALID_HANDLE;

//--- state carried bar to bar (rebuilt from scratch on full recalculation)
double   g_lastPH, g_lastPL, g_boUpLevel, g_boDnLevel;
int      g_boUpBar, g_boDnBar, g_lastSigBar;
datetime g_lastAlertBar = 0;
string   g_panel = "TRS_panel";
int      s_lastProcessed = -1;

#define NONE_BAR (-1000000000)

//+------------------------------------------------------------------+
int OnInit()
  {
   if(InpEmaFast < 1 || InpEmaSlow < 1 || InpEmaPullback < 1 || InpAtrPeriod < 1 ||
      InpRsiPeriod < 1 || InpAdxPeriod < 1 || InpPivotLen < 1 || InpPbLookback < 1 ||
      InpSlAtr <= 0 || InpTpAtr <= 0)
     {
      Print("TrendRetestSignals: invalid input values");
      return INIT_PARAMETERS_INCORRECT;
     }

   SetIndexBuffer(0, BufBuy, INDICATOR_DATA);
   SetIndexBuffer(1, BufSell, INDICATOR_DATA);
   SetIndexBuffer(2, BufSL, INDICATOR_DATA);
   SetIndexBuffer(3, BufTP, INDICATOR_DATA);
   SetIndexBuffer(4, BufEmaF, INDICATOR_DATA);
   SetIndexBuffer(5, BufEmaS, INDICATOR_DATA);
   SetIndexBuffer(6, BufEmaP, INDICATOR_DATA);
   SetIndexBuffer(7, BufAtr, INDICATOR_CALCULATIONS);
   SetIndexBuffer(8, BufState, INDICATOR_CALCULATIONS);

   PlotIndexSetInteger(0, PLOT_ARROW, 233);   // up arrow
   PlotIndexSetInteger(1, PLOT_ARROW, 234);   // down arrow
   PlotIndexSetInteger(2, PLOT_ARROW, 158);   // small dash
   PlotIndexSetInteger(3, PLOT_ARROW, 158);
   PlotIndexSetInteger(0, PLOT_ARROW_SHIFT, 12);
   PlotIndexSetInteger(1, PLOT_ARROW_SHIFT, -12);
   for(int p = 0; p < 7; p++)
      PlotIndexSetDouble(p, PLOT_EMPTY_VALUE, EMPTY_VALUE);
   if(!InpShowLevels)
     {
      PlotIndexSetInteger(2, PLOT_DRAW_TYPE, DRAW_NONE);
      PlotIndexSetInteger(3, PLOT_DRAW_TYPE, DRAW_NONE);
     }
   if(!InpShowEmas)
      for(int p = 4; p < 7; p++)
         PlotIndexSetInteger(p, PLOT_DRAW_TYPE, DRAW_NONE);

   hEmaF = iMA(_Symbol, _Period, InpEmaFast, 0, MODE_EMA, PRICE_CLOSE);
   hEmaS = iMA(_Symbol, _Period, InpEmaSlow, 0, MODE_EMA, PRICE_CLOSE);
   hEmaP = iMA(_Symbol, _Period, InpEmaPullback, 0, MODE_EMA, PRICE_CLOSE);
   hRsi  = iRSI(_Symbol, _Period, InpRsiPeriod, PRICE_CLOSE);
   hAtr  = iATR(_Symbol, _Period, InpAtrPeriod);
   hAdx  = iADXWilder(_Symbol, _Period, InpAdxPeriod);
   if(hEmaF == INVALID_HANDLE || hEmaS == INVALID_HANDLE || hEmaP == INVALID_HANDLE ||
      hRsi == INVALID_HANDLE || hAtr == INVALID_HANDLE || hAdx == INVALID_HANDLE)
     {
      Print("TrendRetestSignals: failed to create indicator handles");
      return INIT_FAILED;
     }
   IndicatorSetString(INDICATOR_SHORTNAME, "TrendRetest Signals");
   IndicatorSetInteger(INDICATOR_DIGITS, _Digits);
   return INIT_SUCCEEDED;
  }

//+------------------------------------------------------------------+
void OnDeinit(const int reason)
  {
   IndicatorRelease(hEmaF);
   IndicatorRelease(hEmaS);
   IndicatorRelease(hEmaP);
   IndicatorRelease(hRsi);
   IndicatorRelease(hAtr);
   IndicatorRelease(hAdx);
   ObjectDelete(0, g_panel);
  }

//+------------------------------------------------------------------+
void ResetState()
  {
   g_lastPH = EMPTY_VALUE;
   g_lastPL = EMPTY_VALUE;
   g_boUpLevel = 0;
   g_boDnLevel = 0;
   g_boUpBar = NONE_BAR;
   g_boDnBar = NONE_BAR;
   g_lastSigBar = NONE_BAR;
  }

//+------------------------------------------------------------------+
int OnCalculate(const int rates_total, const int prev_calculated,
                const datetime &time[], const double &open[], const double &high[],
                const double &low[], const double &close[], const long &tick_volume[],
                const long &volume[], const int &spread[])
  {
   int L = InpPivotLen;
   int warm = MathMax(InpEmaSlow, MathMax(2 * L + 1, InpAdxPeriod * 3));
   if(rates_total < warm + 10)
      return 0;

   //--- copy indicator data (arrays are indexed oldest -> newest, like time[])
   double emaF[], emaS[], emaP[], rsiV[], atrV[], adxV[];
   ArraySetAsSeries(emaF, false);
   ArraySetAsSeries(emaS, false);
   ArraySetAsSeries(emaP, false);
   ArraySetAsSeries(rsiV, false);
   ArraySetAsSeries(atrV, false);
   ArraySetAsSeries(adxV, false);
   if(CopyBuffer(hEmaF, 0, 0, rates_total, emaF) != rates_total) return 0;
   if(CopyBuffer(hEmaS, 0, 0, rates_total, emaS) != rates_total) return 0;
   if(CopyBuffer(hEmaP, 0, 0, rates_total, emaP) != rates_total) return 0;
   if(CopyBuffer(hRsi, 0, 0, rates_total, rsiV) != rates_total) return 0;
   if(CopyBuffer(hAtr, 0, 0, rates_total, atrV) != rates_total) return 0;
   if(CopyBuffer(hAdx, 0, 0, rates_total, adxV) != rates_total) return 0;

   //--- full recalculation on first run / history change; else only new closed bars
   int start;
   if(prev_calculated == 0 || prev_calculated > rates_total)
     {
      ResetState();
      ArrayInitialize(BufBuy, EMPTY_VALUE);
      ArrayInitialize(BufSell, EMPTY_VALUE);
      ArrayInitialize(BufSL, EMPTY_VALUE);
      ArrayInitialize(BufTP, EMPTY_VALUE);
      ArrayInitialize(BufState, 0);
      ArrayInitialize(BufEmaF, EMPTY_VALUE);
      ArrayInitialize(BufEmaS, EMPTY_VALUE);
      ArrayInitialize(BufEmaP, EMPTY_VALUE);
      ArrayInitialize(BufAtr, 0);
      start = 0;
      if(InpMaxBars > 0 && rates_total - InpMaxBars > 0)
         start = rates_total - InpMaxBars;
     }
   else
      start = prev_calculated - 1;   // re-evaluate the bar that just closed

   //--- lines are drawn on every bar including the forming one
   for(int i = MathMax(start, 0); i < rates_total; i++)
     {
      BufEmaF[i] = emaF[i];
      BufEmaS[i] = emaS[i];
      BufEmaP[i] = emaP[i];
      BufAtr[i]  = atrV[i];
      if(i > rates_total - 2)        // forming bar never carries a signal
        {
         BufBuy[i] = EMPTY_VALUE; BufSell[i] = EMPTY_VALUE;
         BufSL[i] = EMPTY_VALUE;  BufTP[i] = EMPTY_VALUE; BufState[i] = 0;
        }
     }

   //--- signals: only CLOSED bars (index rates_total-1 is still forming)
   int lastClosed = rates_total - 2;
   if(prev_calculated == 0 || prev_calculated > rates_total)
      s_lastProcessed = start - 1;

   for(int i = s_lastProcessed + 1; i <= lastClosed; i++)
     {
      if(i < 0) continue;
      BufBuy[i] = EMPTY_VALUE;
      BufSell[i] = EMPTY_VALUE;
      BufSL[i] = EMPTY_VALUE;
      BufTP[i] = EMPTY_VALUE;
      BufState[i] = 0;

      //--- confirm swing pivot at bar j = i - L
      int j = i - L;
      if(j - L >= 0)
        {
         bool isPH = true, isPL = true;
         for(int k = j - L; k <= i; k++)
           {
            if(k == j) continue;
            if(high[k] >= high[j]) isPH = false;
            if(low[k] <= low[j])   isPL = false;
           }
         if(isPH) g_lastPH = high[j];
         if(isPL) g_lastPL = low[j];
        }
      //--- breakout tracking
      if(g_lastPH != EMPTY_VALUE && i > 0 && close[i] > g_lastPH && close[i - 1] <= g_lastPH)
        { g_boUpLevel = g_lastPH; g_boUpBar = i; }
      if(g_lastPL != EMPTY_VALUE && i > 0 && close[i] < g_lastPL && close[i - 1] >= g_lastPL)
        { g_boDnLevel = g_lastPL; g_boDnBar = i; }

      if(i < warm || atrV[i] <= 0) continue;
      if(i - g_lastSigBar <= InpCooldown) continue;

      bool upTrend = emaF[i] > emaS[i] && close[i] > emaS[i];
      bool dnTrend = emaF[i] < emaS[i] && close[i] < emaS[i];
      bool strong  = adxV[i] >= InpAdxMin;
      bool body    = MathAbs(close[i] - open[i]) >= InpMinBodyAtr * atrV[i];
      bool bull = close[i] > open[i], bear = close[i] < open[i];
      double loWin = low[i], hiWin = high[i];
      for(int k = i - InpPbLookback + 1; k <= i; k++)
        {
         loWin = MathMin(loWin, low[k]);
         hiWin = MathMax(hiWin, high[k]);
        }

      int sig = 0, setup = 0;
      if(strong && body)
        {
         if(upTrend && bull)
           {
            if(InpUsePullback && loWin <= emaP[i] && close[i] > emaP[i] && rsiV[i] > 50 && rsiV[i - 1] <= 55)
              { sig = 1; setup = 1; }
            else if(InpUseRetest && i - g_boUpBar > 0 && i - g_boUpBar <= InpRetestBars &&
                    low[i] <= g_boUpLevel + InpRetestTolAtr * atrV[i] && close[i] > g_boUpLevel)
              { sig = 1; setup = 2; }
           }
         else if(dnTrend && bear)
           {
            if(InpUsePullback && hiWin >= emaP[i] && close[i] < emaP[i] && rsiV[i] < 50 && rsiV[i - 1] >= 45)
              { sig = -1; setup = 1; }
            else if(InpUseRetest && i - g_boDnBar > 0 && i - g_boDnBar <= InpRetestBars &&
                    high[i] >= g_boDnLevel - InpRetestTolAtr * atrV[i] && close[i] < g_boDnLevel)
              { sig = -1; setup = 2; }
           }
        }

      if(sig != 0)
        {
         g_lastSigBar = i;
         if(setup == 2)
           {
            if(sig == 1) g_boUpBar = NONE_BAR;
            else         g_boDnBar = NONE_BAR;
           }
         double a = atrV[i];
         double entry = close[i];
         if(sig == 1)
           {
            BufBuy[i] = low[i];
            BufSL[i]  = entry - InpSlAtr * a;
            BufTP[i]  = entry + InpTpAtr * a;
           }
         else
           {
            BufSell[i] = high[i];
            BufSL[i]   = entry + InpSlAtr * a;
            BufTP[i]   = entry - InpTpAtr * a;
           }
         BufState[i] = sig * setup;   // +-1 pullback, +-2 retest (read by the EA)

         //--- alert only for the bar that just closed, once
         if(i == lastClosed && prev_calculated > 0 && time[i] != g_lastAlertBar)
           {
            g_lastAlertBar = time[i];
            SendAlerts(sig, setup, entry, BufSL[i], BufTP[i]);
           }
         if(InpShowPanel)
            UpdatePanel(time[i], sig, setup, entry, BufSL[i], BufTP[i]);
        }
     }
   s_lastProcessed = MathMax(s_lastProcessed, lastClosed);
   return rates_total;
  }

//+------------------------------------------------------------------+
string SetupName(int setup) { return setup == 2 ? "Breakout-Retest" : "Trend Pullback"; }

//+------------------------------------------------------------------+
void SendAlerts(int sig, int setup, double entry, double sl, double tp)
  {
   string msg = StringFormat("%s %s %s | %s | Entry~%s SL %s TP %s",
                             _Symbol, EnumToString((ENUM_TIMEFRAMES)_Period),
                             sig == 1 ? "BUY" : "SELL", SetupName(setup),
                             DoubleToString(entry, _Digits), DoubleToString(sl, _Digits),
                             DoubleToString(tp, _Digits));
   if(InpAlertPopup) Alert(msg);
   if(InpAlertSound) PlaySound("alert.wav");
   if(InpAlertPush)  SendNotification(msg);
   if(InpAlertEmail) SendMail("TrendRetest signal", msg);
  }

//+------------------------------------------------------------------+
void UpdatePanel(datetime t, int sig, int setup, double entry, double sl, double tp)
  {
   string txt = StringFormat("Last: %s %s  %s  E %s  SL %s  TP %s",
                             sig == 1 ? "BUY" : "SELL", SetupName(setup),
                             TimeToString(t, TIME_DATE | TIME_MINUTES),
                             DoubleToString(entry, _Digits), DoubleToString(sl, _Digits),
                             DoubleToString(tp, _Digits));
   if(ObjectFind(0, g_panel) < 0)
     {
      ObjectCreate(0, g_panel, OBJ_LABEL, 0, 0, 0);
      ObjectSetInteger(0, g_panel, OBJPROP_CORNER, CORNER_LEFT_UPPER);
      ObjectSetInteger(0, g_panel, OBJPROP_XDISTANCE, 10);
      ObjectSetInteger(0, g_panel, OBJPROP_YDISTANCE, 22);
      ObjectSetInteger(0, g_panel, OBJPROP_FONTSIZE, 9);
      ObjectSetInteger(0, g_panel, OBJPROP_SELECTABLE, false);
     }
   ObjectSetInteger(0, g_panel, OBJPROP_COLOR, sig == 1 ? clrLimeGreen : clrTomato);
   ObjectSetString(0, g_panel, OBJPROP_TEXT, txt);
  }
//+------------------------------------------------------------------+
