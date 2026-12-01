//+------------------------------------------------------------------+
//|                                         TrendRetestTester.mq5    |
//|  Strategy Tester companion for TrendRetestSignals.mq5.           |
//|                                                                  |
//|  Purpose: measure the indicator's real win rate and risk:reward  |
//|  on YOUR broker's history (e.g. Exness EURUSDm, XAUUSDm) inside  |
//|  the MT5 Strategy Tester.                                        |
//|                                                                  |
//|  SAFETY: this EA refuses to run on a live or demo chart. It only |
//|  works inside the Strategy Tester, so it can never place a real  |
//|  trade.                                                          |
//+------------------------------------------------------------------+
#property copyright "TradePilot"
#property version   "1.00"
#property description "Backtest-only EA for TrendRetestSignals. Will not run outside the Strategy Tester."

#include <Trade/Trade.mqh>

input group "Indicator settings (keep the same as on your chart)"
input int    InpEmaFast      = 50;
input int    InpEmaSlow      = 200;
input int    InpEmaPullback  = 20;
input int    InpAdxPeriod    = 14;
input double InpAdxMin       = 20.0;
input bool   InpUsePullback  = false;
input bool   InpUseRetest    = true;
input int    InpRsiPeriod    = 14;
input int    InpPbLookback   = 3;
input int    InpPivotLen     = 5;
input int    InpRetestBars   = 12;
input double InpRetestTolAtr = 0.25;
input double InpMinBodyAtr   = 0.2;
input int    InpCooldown     = 3;
input int    InpAtrPeriod    = 14;
input double InpSlAtr        = 1.5;
input double InpTpAtr        = 1.5;
input group "Tester"
input double InpRiskPercent  = 1.0;   // Risk per trade (% of balance)
input long   InpMagic        = 26120101;

int      hSig = INVALID_HANDLE;
CTrade   trade;
datetime g_lastBar = 0;

//+------------------------------------------------------------------+
int OnInit()
  {
   if(!MQLInfoInteger(MQL_TESTER))
     {
      Alert("TrendRetestTester works ONLY in the Strategy Tester. It never trades on a real/demo chart.");
      return INIT_FAILED;
     }
   hSig = iCustom(_Symbol, _Period, "TrendRetestSignals",
                  InpEmaFast, InpEmaSlow, InpEmaPullback, InpAdxPeriod, InpAdxMin,
                  InpUsePullback, InpUseRetest, InpRsiPeriod, InpPbLookback, InpPivotLen,
                  InpRetestBars, InpRetestTolAtr, InpMinBodyAtr, InpCooldown,
                  InpAtrPeriod, InpSlAtr, InpTpAtr,
                  false, false, false, false, false, false, false, 0);
   if(hSig == INVALID_HANDLE)
     {
      Print("Cannot load TrendRetestSignals. Put it in MQL5/Indicators and compile it first.");
      return INIT_FAILED;
     }
   trade.SetExpertMagicNumber(InpMagic);
   return INIT_SUCCEEDED;
  }

void OnDeinit(const int reason) { IndicatorRelease(hSig); }

//+------------------------------------------------------------------+
bool HasPosition()
  {
   for(int i = PositionsTotal() - 1; i >= 0; i--)
     {
      ulong t = PositionGetTicket(i);
      if(t > 0 && PositionGetString(POSITION_SYMBOL) == _Symbol &&
         PositionGetInteger(POSITION_MAGIC) == InpMagic)
         return true;
     }
   return false;
  }

//+------------------------------------------------------------------+
double LotsForRisk(double slDistance)
  {
   double tickVal  = SymbolInfoDouble(_Symbol, SYMBOL_TRADE_TICK_VALUE_LOSS);
   double tickSize = SymbolInfoDouble(_Symbol, SYMBOL_TRADE_TICK_SIZE);
   double step     = SymbolInfoDouble(_Symbol, SYMBOL_VOLUME_STEP);
   double vmin     = SymbolInfoDouble(_Symbol, SYMBOL_VOLUME_MIN);
   double vmax     = SymbolInfoDouble(_Symbol, SYMBOL_VOLUME_MAX);
   if(tickVal <= 0 || tickSize <= 0 || slDistance <= 0) return vmin;
   double riskMoney = AccountInfoDouble(ACCOUNT_BALANCE) * InpRiskPercent / 100.0;
   double lots = riskMoney / (slDistance / tickSize * tickVal);
   lots = MathFloor(lots / step) * step;
   return MathMax(vmin, MathMin(vmax, lots));
  }

//+------------------------------------------------------------------+
void OnTick()
  {
   datetime bar = iTime(_Symbol, _Period, 0);
   if(bar == g_lastBar) return;          // act once per new bar
   g_lastBar = bar;
   if(HasPosition()) return;             // one position at a time (same as the Python test)

   // buffers: 0 Buy, 1 Sell, 7 ATR, 8 state; shift 1 = the bar that just closed
   double buy[1], sell[1], atr[1];
   if(CopyBuffer(hSig, 0, 1, 1, buy) != 1) return;
   if(CopyBuffer(hSig, 1, 1, 1, sell) != 1) return;
   if(CopyBuffer(hSig, 7, 1, 1, atr) != 1) return;
   if(atr[0] <= 0 || atr[0] == EMPTY_VALUE) return;

   double slDist = InpSlAtr * atr[0], tpDist = InpTpAtr * atr[0];
   if(buy[0] != EMPTY_VALUE && buy[0] != 0)
     {
      double ask = SymbolInfoDouble(_Symbol, SYMBOL_ASK);
      trade.Buy(LotsForRisk(slDist), _Symbol, ask,
                NormalizeDouble(ask - slDist, _Digits), NormalizeDouble(ask + tpDist, _Digits), "TRS buy");
     }
   else if(sell[0] != EMPTY_VALUE && sell[0] != 0)
     {
      double bid = SymbolInfoDouble(_Symbol, SYMBOL_BID);
      trade.Sell(LotsForRisk(slDist), _Symbol, bid,
                 NormalizeDouble(bid + slDist, _Digits), NormalizeDouble(bid - tpDist, _Digits), "TRS sell");
     }
  }
//+------------------------------------------------------------------+
